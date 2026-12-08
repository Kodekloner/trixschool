function createManualCommentAutosave(tableSelector, statusSelector, retrySelector) {
    const table = $(tableSelector);
    const status = $(statusSelector);
    const retry = $(retrySelector);
    const drafts = new Map();
    let scope = null;
    let loadVersion = 0;

    function commentKey(filters, studentId) {
        return JSON.stringify([filters.RemarkType, filters.staffid, filters.session, filters.term, filters.resultType, studentId]);
    }

    function updateStatus() {
        const entries = Array.from(drafts.values());
        const failed = entries.find(entry => entry.error);
        const saving = entries.some(entry => entry.inFlight);
        status.text(failed ? failed.error : (saving ? 'Saving comments…' : 'Comments saved.'));
        retry.prop('hidden', !failed);
    }

    function save(entry) {
        if (entry.inFlight) return;

        const sent = entry.payload;
        entry.inFlight = true;
        entry.error = '';
        updateStatus();

        function finish(error) {
            entry.inFlight = false;
            if (entry.payload !== sent) {
                save(entry);
                return;
            }
            entry.error = error;
            entry.saved = !error;
            updateStatus();
        }

        $.ajax({
            url: '../../../phpscript/updateStudentmancomment.php',
            method: 'POST',
            data: sent,
            dataType: 'json',
            success: function (response) {
                finish(response && response.ok === true ? '' : 'The comment could not be saved.');
            },
            error: function (request) {
                finish((request.responseJSON && request.responseJSON.message) || 'The comment could not be saved.');
            }
        });
    }

    table.on('input', '.britishfield', function () {
        if (!scope) return;

        const field = $(this);
        const studentId = field.data('id');
        const key = commentKey(scope, studentId);
        const entry = drafts.get(key) || {};
        entry.payload = Object.assign({}, scope, { studentid: studentId, extcomment: field.val() });
        entry.saved = false;
        drafts.set(key, entry);
        save(entry);
    });

    retry.on('click', function () {
        drafts.forEach(entry => {
            if (entry.error) save(entry);
        });
    });

    window.addEventListener('beforeunload', function (event) {
        if (Array.from(drafts.values()).some(entry => !entry.saved)) {
            event.preventDefault();
            event.returnValue = '';
        }
    });

    function clear() {
        scope = null;
        loadVersion++;
    }

    function load(filters) {
        clear();
        const version = loadVersion;
        drafts.forEach((entry, key) => {
            if (entry.saved) drafts.delete(key);
        });
        table.html('<i class="fa fa-circle-o-notch fa-spin"></i> Processing…');

        function loadFailed() {
            if (version === loadVersion) table.text('Could not load student comments. Try loading the list again.');
        }

        $.ajax({
            url: '../../../phpscript/view-studentmanualcomment.php',
            method: 'POST',
            data: filters,
            dataType: 'html',
            success: function (html) {
                if (version !== loadVersion) return;
                if (!/^\s*<table\b/i.test(html)) {
                    loadFailed();
                    return;
                }

                scope = filters;
                table.html(html);
                table.find('.britishfield').each(function () {
                    const field = $(this);
                    const entry = drafts.get(commentKey(scope, field.data('id')));
                    if (entry) field.val(entry.payload.extcomment);
                });
            },
            error: loadFailed
        });
    }

    return { clear, load };
}
