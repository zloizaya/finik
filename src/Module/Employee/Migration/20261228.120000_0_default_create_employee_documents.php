<?php

declare(strict_types=1);

namespace App\Module\Employee\Migration;

use App\Module\Employee\Domain\ValueObject\EmployeeDocumentKindDefaults;
use Cycle\Migrations\Migration;

/**
 * Модуль Employee, этап 1: справочник видов документов и документы сотрудников.
 */
class OrmDefaultCreateEmployeeDocuments extends Migration
{
    /** @psalm-suppress InvalidClassConstantType Cycle объявляет DATABASE без типа (null). */
    protected const DATABASE = 'default';

    public function up(): void
    {
        $statements = [
            <<<'SQL'
                CREATE TABLE public.employee_document_kinds (
                    id integer NOT NULL,
                    code character varying(64) NOT NULL,
                    name character varying(255) NOT NULL,
                    requires_expiry boolean DEFAULT false NOT NULL,
                    sort_order integer DEFAULT 0 NOT NULL,
                    is_active boolean DEFAULT true NOT NULL,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone
                )
            SQL,
            <<<'SQL'
                CREATE TABLE public.employee_documents (
                    id integer NOT NULL,
                    employee_id integer NOT NULL,
                    kind_id integer NOT NULL,
                    series character varying(64),
                    number character varying(64) NOT NULL,
                    issued_at date,
                    issued_by character varying(255),
                    expires_at date,
                    file_attachment_id integer,
                    status character varying(16) DEFAULT 'active' NOT NULL,
                    comment text,
                    created_at timestamp(0) without time zone NOT NULL,
                    updated_at timestamp(0) without time zone,
                    CONSTRAINT employee_documents_status_check CHECK (status IN ('active', 'archived'))
                )
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.employee_document_kinds_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                CREATE SEQUENCE public.employee_documents_id_seq
                    AS integer
                    START WITH 1
                    INCREMENT BY 1
                    NO MINVALUE
                    NO MAXVALUE
                    CACHE 1
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.employee_document_kinds_id_seq OWNED BY public.employee_document_kinds.id
            SQL,
            <<<'SQL'
                ALTER SEQUENCE public.employee_documents_id_seq OWNED BY public.employee_documents.id
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.employee_document_kinds ALTER COLUMN id SET DEFAULT nextval('public.employee_document_kinds_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.employee_documents ALTER COLUMN id SET DEFAULT nextval('public.employee_documents_id_seq'::regclass)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.employee_document_kinds
                    ADD CONSTRAINT employee_document_kinds_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.employee_documents
                    ADD CONSTRAINT employee_documents_pkey PRIMARY KEY (id)
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.employee_documents
                    ADD CONSTRAINT fk_employee_documents_employee FOREIGN KEY (employee_id) REFERENCES public.employees(id) ON UPDATE CASCADE ON DELETE CASCADE
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.employee_documents
                    ADD CONSTRAINT fk_employee_documents_kind FOREIGN KEY (kind_id) REFERENCES public.employee_document_kinds(id) ON UPDATE CASCADE ON DELETE RESTRICT
            SQL,
            <<<'SQL'
                ALTER TABLE ONLY public.employee_documents
                    ADD CONSTRAINT fk_employee_documents_file FOREIGN KEY (file_attachment_id) REFERENCES public.attachments(id) ON UPDATE CASCADE ON DELETE SET NULL
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX employee_document_kinds_unique_code ON public.employee_document_kinds USING btree (code)
            SQL,
            <<<'SQL'
                CREATE UNIQUE INDEX employee_documents_unique_number ON public.employee_documents USING btree (employee_id, kind_id, number)
            SQL,
            <<<'SQL'
                CREATE INDEX employee_documents_index_employee ON public.employee_documents USING btree (employee_id)
            SQL,
            <<<'SQL'
                CREATE INDEX employee_documents_index_kind ON public.employee_documents USING btree (kind_id)
            SQL,
            <<<'SQL'
                CREATE INDEX employee_documents_index_expires ON public.employee_documents USING btree (expires_at)
            SQL,
        ];

        foreach ($statements as $statement) {
            $this->database()->execute($statement);
        }

        foreach (EmployeeDocumentKindDefaults::definitions() as $definition) {
            $this->database()->execute(
                <<<'SQL'
                    INSERT INTO public.employee_document_kinds (code, name, requires_expiry, sort_order, is_active, created_at)
                    VALUES (:code, :name, :requiresExpiry, :sortOrder, true, CURRENT_TIMESTAMP)
                    ON CONFLICT (code) DO NOTHING
                SQL,
                [
                    'code' => $definition['code'],
                    'name' => $definition['name'],
                    'requiresExpiry' => $definition['requiresExpiry'] ? 'true' : 'false',
                    'sortOrder' => $definition['sortOrder'],
                ],
            );
        }
    }

    public function down(): void
    {
        foreach ([
            'DROP TABLE IF EXISTS public.employee_documents CASCADE',
            'DROP TABLE IF EXISTS public.employee_document_kinds CASCADE',
            'DROP SEQUENCE IF EXISTS public.employee_documents_id_seq',
            'DROP SEQUENCE IF EXISTS public.employee_document_kinds_id_seq',
        ] as $statement) {
            $this->database()->execute($statement);
        }
    }
}
