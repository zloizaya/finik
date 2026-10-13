(function () {
    var page = document.querySelector('[data-qa="approval-page"]');
    var result = document.getElementById('result');
    var approveBtn = document.querySelector('[data-qa="approval-approve"]');
    var rejectBtn = document.querySelector('[data-qa="approval-reject"]');
    var comment = document.getElementById('comment');
    var base = window.location.pathname.replace(/\/$/, '');

    function decide(action) {
        var payload = {comment: comment ? comment.value : ''};
        fetch(base + '/' + action, {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify(payload)
        }).then(function (r) {
            return r.json().catch(function () { return null; }).then(function (data) { return {ok: r.ok, data: data}; });
        }).then(function (res) {
            result.style.display = 'block';
            if (res.ok) {
                result.className = 'ok';
                result.textContent = 'Решение принято.';
                approveBtn.disabled = true;
                rejectBtn.disabled = true;
                if (comment) comment.disabled = true;
            } else {
                result.className = 'err';
                result.textContent = (res.data && res.data.error_message) ? res.data.error_message : 'Ошибка. Попробуйте позже.';
            }
        });
    }

    if (approveBtn) approveBtn.addEventListener('click', function () { decide('approve'); });
    if (rejectBtn) rejectBtn.addEventListener('click', function () { decide('reject'); });
})();
