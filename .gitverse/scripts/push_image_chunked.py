#!/usr/bin/env python3
"""Публикует Docker-save tar в registry через chunked upload.

Kaniko и `crane push` отправляют каждый blob одним PATCH, а GitVerse
Registry ограничен общей квотой по всем container-пакетам (320 MiB): крупный
слой отклоняется QRATOR по `413`, а новые слои не помещаются, пока в registry
лежат blob'ы старой версии. Этот скрипт читает tar от Kaniko, перед загрузкой
удаляет blob'ы, на которые ссылались только перезаписываемые теги, и
загружает новые blob'ы частями через Docker Registry HTTP API v2, после чего
публикует schema2 manifest. Старый manifest перезаписываемого тега на время
загрузки может стать недоступен.

Использование:
    python3 .gitverse/scripts/push_image_chunked.py \\
        finikerp-frontend.tar \\
        gitverse.ru/zloizaya/finikerp-frontend:<sha> latest
"""

from __future__ import annotations

import argparse
import base64
import hashlib
import io
import json
import os
import re
import sys
import tarfile
import urllib.error
import urllib.parse
import urllib.request
from typing import BinaryIO, Callable

MANIFEST_MEDIA_TYPE = "application/vnd.docker.distribution.manifest.v2+json"
CONFIG_MEDIA_TYPE = "application/vnd.docker.container.image.v1+json"
LAYER_MEDIA_TYPE = "application/vnd.docker.image.rootfs.diff.tar.gzip"
DEFAULT_CHUNK_SIZE = 8 * 1024 * 1024
HTTP_TIMEOUT = 300


class PushError(RuntimeError):
    pass


def normalize_member_name(name: str) -> str:
    if name.startswith("./"):
        name = name[2:]
    return name.lstrip("/")


def split_image_ref(image_ref: str) -> tuple[str, str, str]:
    if "/" not in image_ref:
        raise PushError(f"invalid image reference (missing registry): {image_ref}")
    registry, rest = image_ref.split("/", 1)
    if "@" in rest:
        raise PushError(f"digest image references are not supported: {image_ref}")
    last_slash = rest.rfind("/")
    colon = rest.find(":", last_slash + 1)
    if colon == -1:
        repo, tag = rest, "latest"
    else:
        repo, tag = rest[:colon], rest[colon + 1 :]
    if not registry or not repo or not tag:
        raise PushError(f"invalid image reference: {image_ref}")
    return registry, repo, tag


def load_credentials(registry: str) -> tuple[str, str]:
    docker_config_dir = os.environ.get("DOCKER_CONFIG") or os.path.expanduser("~/.docker")
    config_path = os.path.join(docker_config_dir, "config.json")
    try:
        with open(config_path, encoding="utf-8") as config_file:
            config = json.load(config_file)
    except OSError as exc:
        raise PushError(f"cannot read Docker config {config_path}: {exc}") from exc
    except json.JSONDecodeError as exc:
        raise PushError(f"invalid Docker config {config_path}: {exc}") from exc

    for key, value in (config.get("auths") or {}).items():
        normalized = key
        if "://" in normalized:
            normalized = normalized.split("://", 1)[1]
        normalized = normalized.split("/", 1)[0]
        if normalized != registry:
            continue
        encoded_auth = value.get("auth") if isinstance(value, dict) else None
        if not encoded_auth:
            raise PushError(f"auth entry for {registry} has no 'auth' field")
        try:
            decoded = base64.b64decode(encoded_auth).decode("utf-8")
        except (ValueError, UnicodeDecodeError) as exc:
            raise PushError(f"cannot decode auth entry for {registry}: {exc}") from exc
        username, separator, password = decoded.partition(":")
        if not separator:
            raise PushError(f"auth entry for {registry} is not in 'username:password' format")
        return username, password

    raise PushError(f"no credentials for {registry} in {config_path}")


class RegistryClient:
    def __init__(self, host: str, username: str, password: str) -> None:
        self.host = host
        self.base_url = f"https://{host}"
        credentials = f"{username}:{password}".encode("utf-8")
        self.auth_header = "Basic " + base64.b64encode(credentials).decode("ascii")

    def resolve(self, url: str) -> str:
        if url.startswith("http://") or url.startswith("https://"):
            return url
        if url.startswith("/"):
            return self.base_url + url
        return self.base_url + "/" + url

    def request(
        self,
        method: str,
        url: str,
        *,
        data: bytes | None = None,
        headers: dict[str, str] | None = None,
        allowed_statuses: tuple[int, ...] = (),
    ) -> tuple[int, dict[str, str], bytes]:
        full_url = self.resolve(url)
        request_headers = {"Authorization": self.auth_header}
        if headers:
            request_headers.update(headers)
        request = urllib.request.Request(
            full_url, data=data, headers=request_headers, method=method
        )
        try:
            with urllib.request.urlopen(request, timeout=HTTP_TIMEOUT) as response:
                return response.status, dict(response.headers.items()), response.read()
        except urllib.error.HTTPError as exc:
            body = exc.read()
            if exc.code in allowed_statuses:
                return exc.code, dict(exc.headers.items()), body
            preview = body[:1000].decode("utf-8", errors="replace")
            raise PushError(f"{method} {full_url} -> HTTP {exc.code}: {preview}") from exc
        except urllib.error.URLError as exc:
            raise PushError(f"{method} {full_url} failed: {exc.reason}") from exc

    @staticmethod
    def header(headers: dict[str, str], name: str) -> str | None:
        for key, value in headers.items():
            if key.lower() == name.lower():
                return value
        return None

    def blob_exists(self, repo: str, digest: str) -> bool:
        status, _, body = self.request(
            "HEAD", f"/v2/{repo}/blobs/{digest}", allowed_statuses=(404,)
        )
        if status == 404:
            return False
        if status == 200:
            return True
        raise PushError(f"unexpected HEAD blob status {status}: {body[:200]!r}")

    def upload_blob(
        self,
        repo: str,
        stream: BinaryIO,
        size: int,
        expected_digest: str | None,
        chunk_size: int,
    ) -> str:
        status, headers, body = self.request("POST", f"/v2/{repo}/blobs/uploads/")
        if status != 202:
            raise PushError(f"unexpected upload start status {status}: {body[:200]!r}")
        location = self.header(headers, "Location")
        if not location:
            raise PushError("registry did not return upload Location header")
        upload_url = self.resolve(location)

        hasher = hashlib.sha256()
        offset = 0
        try:
            while offset < size:
                chunk = stream.read(min(chunk_size, size - offset))
                if not chunk:
                    raise PushError(
                        f"unexpected EOF while reading blob: expected {size} bytes, got {offset}"
                    )
                hasher.update(chunk)
                end = offset + len(chunk) - 1
                status, headers, body = self.request(
                    "PATCH",
                    upload_url,
                    data=chunk,
                    headers={
                        "Content-Type": "application/octet-stream",
                        "Content-Range": f"{offset}-{end}",
                    },
                )
                if status != 202:
                    raise PushError(f"unexpected PATCH status {status}: {body[:200]!r}")
                next_location = self.header(headers, "Location")
                if next_location:
                    upload_url = self.resolve(next_location)
                offset += len(chunk)

            digest = "sha256:" + hasher.hexdigest()
            if expected_digest is not None and digest != expected_digest:
                raise PushError(
                    f"blob digest mismatch: expected {expected_digest}, got {digest}"
                )

            separator = "&" if "?" in upload_url else "?"
            final_url = upload_url + separator + urllib.parse.urlencode({"digest": digest})
            status, _, body = self.request(
                "PUT",
                final_url,
                data=b"",
                headers={"Content-Type": "application/octet-stream"},
            )
            if status not in (201, 202):
                raise PushError(f"unexpected upload commit status {status}: {body[:200]!r}")
        except PushError:
            self.cancel_upload(upload_url)
            raise
        return digest

    def cancel_upload(self, upload_url: str) -> None:
        try:
            self.request(
                "DELETE",
                upload_url,
                allowed_statuses=(200, 202, 404, 405),
            )
        except PushError:
            pass

    def put_manifest(self, repo: str, reference: str, manifest_bytes: bytes) -> None:
        encoded_reference = urllib.parse.quote(reference, safe="")
        status, _, body = self.request(
            "PUT",
            f"/v2/{repo}/manifests/{encoded_reference}",
            data=manifest_bytes,
            headers={
                "Content-Type": MANIFEST_MEDIA_TYPE,
                "Accept": MANIFEST_MEDIA_TYPE,
            },
        )
        if status not in (200, 201):
            raise PushError(f"unexpected manifest PUT status {status}: {body[:200]!r}")

    def get_manifest(self, repo: str, reference: str) -> dict | None:
        encoded_reference = urllib.parse.quote(reference, safe="")
        status, _, body = self.request(
            "GET",
            f"/v2/{repo}/manifests/{encoded_reference}",
            headers={"Accept": MANIFEST_MEDIA_TYPE},
            allowed_statuses=(404,),
        )
        if status == 404:
            return None
        if status != 200:
            raise PushError(f"unexpected manifest GET status {status}: {body[:200]!r}")
        try:
            manifest = json.loads(body)
        except json.JSONDecodeError as exc:
            raise PushError(
                f"invalid manifest JSON for {repo}:{reference}: {exc}"
            ) from exc
        if not isinstance(manifest, dict):
            raise PushError(f"unexpected manifest format for {repo}:{reference}")
        return manifest

    def list_tags(self, repo: str) -> list[str]:
        status, _, body = self.request(
            "GET", f"/v2/{repo}/tags/list", allowed_statuses=(404,)
        )
        if status == 404:
            return []
        if status != 200:
            raise PushError(f"unexpected tags list status {status}: {body[:200]!r}")
        try:
            data = json.loads(body)
        except json.JSONDecodeError as exc:
            raise PushError(f"invalid tags list JSON for {repo}: {exc}") from exc
        tags = data.get("tags") if isinstance(data, dict) else None
        if tags is None:
            return []
        if not isinstance(tags, list) or not all(isinstance(tag, str) for tag in tags):
            raise PushError(f"unexpected tags list format for {repo}")
        return tags

    def delete_blob(self, repo: str, digest: str) -> bool:
        status, _, body = self.request(
            "DELETE",
            f"/v2/{repo}/blobs/{digest}",
            allowed_statuses=(200, 202, 404),
        )
        if status == 404:
            return False
        if status in (200, 202):
            return True
        raise PushError(
            f"unexpected blob DELETE status {status}: {body[:200]!r}"
        )


def expected_digest_from_layer_name(name: str) -> str | None:
    base = normalize_member_name(name).rsplit("/", 1)[-1]
    for suffix in (".tar.gz", ".tgz", ".tar"):
        if base.endswith(suffix):
            candidate = base[: -len(suffix)]
            if re.fullmatch(r"[0-9a-f]{64}", candidate):
                return "sha256:" + candidate
            return None
    if re.fullmatch(r"[0-9a-f]{64}", base):
        return "sha256:" + base
    return None


def read_manifest_json(tf: tarfile.TarFile, member: tarfile.TarInfo) -> dict:
    stream = tf.extractfile(member)
    if stream is None:
        raise PushError("cannot read manifest.json from tarball")
    with stream:
        data = json.load(stream)
    if not isinstance(data, list) or not data or not isinstance(data[0], dict):
        raise PushError("manifest.json is empty or has an unexpected format")
    return data[0]


def open_member_stream(
    tf: tarfile.TarFile, member: tarfile.TarInfo, name: str
) -> BinaryIO:
    stream = tf.extractfile(member)
    if stream is None:
        raise PushError(f"cannot read {name} from tarball")
    return stream


def hash_member(tf: tarfile.TarFile, member: tarfile.TarInfo, name: str) -> tuple[str, int]:
    hasher = hashlib.sha256()
    size = 0
    stream = open_member_stream(tf, member, name)
    with stream:
        while True:
            chunk = stream.read(1024 * 1024)
            if not chunk:
                break
            hasher.update(chunk)
            size += len(chunk)
    return "sha256:" + hasher.hexdigest(), size


def manifest_blob_sizes(manifest: dict) -> dict[str, int]:
    blobs: dict[str, int] = {}
    entries: list[object] = []
    if isinstance(manifest.get("config"), dict):
        entries.append(manifest["config"])
    if isinstance(manifest.get("layers"), list):
        entries.extend(manifest["layers"])
    for entry in entries:
        if not isinstance(entry, dict):
            continue
        digest = entry.get("digest")
        size = entry.get("size")
        if isinstance(digest, str) and isinstance(size, int) and size >= 0:
            blobs[digest] = max(size, blobs.get(digest, 0))
    return blobs


def prune_obsolete_blobs(
    client: RegistryClient,
    repo: str,
    replaced_references: list[str],
    new_digests: set[str],
) -> None:
    references = list(dict.fromkeys(replaced_references))
    protected_digests: set[str] = set()
    for reference in client.list_tags(repo):
        if reference in references:
            continue
        manifest = client.get_manifest(repo, reference)
        if manifest is not None:
            protected_digests.update(manifest_blob_sizes(manifest))

    obsolete: dict[str, int] = {}
    for reference in references:
        manifest = client.get_manifest(repo, reference)
        if manifest is None:
            continue
        for digest, size in manifest_blob_sizes(manifest).items():
            if digest in new_digests or digest in protected_digests:
                continue
            obsolete[digest] = max(size, obsolete.get(digest, 0))

    removed_count = 0
    removed_bytes = 0
    for digest, size in sorted(obsolete.items()):
        if client.delete_blob(repo, digest):
            removed_count += 1
            removed_bytes += size
    if removed_count:
        print(
            f"  pruned {removed_count} obsolete blob(s) ({removed_bytes} bytes)",
            flush=True,
        )
    elif obsolete:
        print(f"  obsolete blobs already absent: {len(obsolete)}", flush=True)
    else:
        print("  no obsolete blobs to prune", flush=True)


def ensure_blob(
    client: RegistryClient,
    repo: str,
    digest_expected: str | None,
    size: int,
    open_stream: Callable[[], BinaryIO],
    chunk_size: int,
    label: str,
) -> str:
    if digest_expected is not None and client.blob_exists(repo, digest_expected):
        print(f"  {digest_expected}: already present ({label})", flush=True)
        return digest_expected
    print(f"  {digest_expected or label}: uploading {size} bytes", flush=True)
    with open_stream() as stream:
        digest = client.upload_blob(repo, stream, size, digest_expected, chunk_size)
    print(f"  {digest}: uploaded", flush=True)
    return digest


def push_image(
    tar_path: str,
    image_ref: str,
    extra_tags: list[str],
    chunk_size: int,
) -> None:
    registry, repo, tag = split_image_ref(image_ref)
    username, password = load_credentials(registry)
    client = RegistryClient(registry, username, password)

    with tarfile.open(tar_path, "r:") as tf:
        members: dict[str, tarfile.TarInfo] = {}
        for member in tf.getmembers():
            members[normalize_member_name(member.name)] = member

        manifest_member = members.get("manifest.json")
        if manifest_member is None:
            raise PushError("manifest.json not found in tarball")
        image = read_manifest_json(tf, manifest_member)

        config_name = image.get("Config")
        layer_names = image.get("Layers")
        if not isinstance(config_name, str) or not isinstance(layer_names, list):
            raise PushError("manifest.json has no Config or Layers")

        config_member = members.get(normalize_member_name(config_name))
        if config_member is None:
            raise PushError(f"config {config_name} not found in tarball")
        config_stream = tf.extractfile(config_member)
        if config_stream is None:
            raise PushError(f"cannot read config {config_name} from tarball")
        with config_stream:
            config_bytes = config_stream.read()
        config_digest = "sha256:" + hashlib.sha256(config_bytes).hexdigest()

        layer_specs: list[tuple[str, tarfile.TarInfo, str, int]] = []
        layer_digest_cache: dict[str, tuple[str, int]] = {}
        for index, layer_name in enumerate(layer_names):
            if not isinstance(layer_name, str):
                raise PushError(f"invalid layer name at index {index}")
            member = members.get(normalize_member_name(layer_name))
            if member is None:
                raise PushError(f"layer {layer_name} not found in tarball")
            cached = layer_digest_cache.get(member.name)
            if cached is None:
                cached = hash_member(tf, member, layer_name)
                layer_digest_cache[member.name] = cached
            computed_digest, computed_size = cached
            expected_digest = expected_digest_from_layer_name(layer_name)
            if expected_digest is not None and expected_digest != computed_digest:
                raise PushError(
                    f"layer digest mismatch for {layer_name}: "
                    f"expected {expected_digest}, got {computed_digest}"
                )
            if member.size != computed_size:
                raise PushError(
                    f"layer size mismatch for {layer_name}: "
                    f"expected {member.size}, got {computed_size}"
                )
            layer_specs.append((layer_name, member, computed_digest, computed_size))

        tag_references = list(dict.fromkeys([tag, *extra_tags]))
        new_digests = {config_digest} | {spec[2] for spec in layer_specs}
        print(f"Pushing {registry}/{repo}:{tag} from {tar_path}", flush=True)
        prune_obsolete_blobs(client, repo, tag_references, new_digests)

        config_digest = ensure_blob(
            client,
            repo,
            config_digest,
            len(config_bytes),
            lambda: io.BytesIO(config_bytes),
            chunk_size,
            config_name,
        )

        layer_descriptors: list[dict[str, object]] = []
        for layer_name, member, expected_digest, size in layer_specs:
            def opener(
                layer_member: tarfile.TarInfo = member,
                name: str = layer_name,
            ) -> BinaryIO:
                return open_member_stream(tf, layer_member, name)

            digest = ensure_blob(
                client,
                repo,
                expected_digest,
                size,
                opener,
                chunk_size,
                layer_name,
            )
            layer_descriptors.append(
                {
                    "mediaType": LAYER_MEDIA_TYPE,
                    "size": size,
                    "digest": digest,
                }
            )

        manifest = {
            "schemaVersion": 2,
            "mediaType": MANIFEST_MEDIA_TYPE,
            "config": {
                "mediaType": CONFIG_MEDIA_TYPE,
                "size": len(config_bytes),
                "digest": config_digest,
            },
            "layers": layer_descriptors,
        }
        manifest_bytes = json.dumps(manifest, separators=(",", ":")).encode("utf-8")

        for reference in tag_references:
            client.put_manifest(repo, reference, manifest_bytes)
            print(f"Published {registry}/{repo}:{reference}", flush=True)


def main(argv: list[str] | None = None) -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("tar_path", help="path to Docker-save tar built by Kaniko")
    parser.add_argument(
        "image_ref",
        help="target image reference, e.g. gitverse.ru/owner/repo:tag",
    )
    parser.add_argument(
        "extra_tags",
        nargs="*",
        help="additional tags in the same repository, e.g. latest",
    )
    parser.add_argument(
        "--chunk-size",
        type=int,
        default=DEFAULT_CHUNK_SIZE,
        help=f"blob upload chunk size in bytes (default: {DEFAULT_CHUNK_SIZE})",
    )
    args = parser.parse_args(argv)
    if args.chunk_size <= 0:
        print("ERROR: --chunk-size must be positive", file=sys.stderr)
        return 2
    try:
        push_image(args.tar_path, args.image_ref, args.extra_tags, args.chunk_size)
    except (PushError, OSError, ValueError, KeyError) as exc:
        print(f"ERROR: {exc}", file=sys.stderr)
        return 1
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
