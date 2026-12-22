(function () {
    'use strict';

    function updateCounter() {
        var messageEl = document.getElementById('cw-message');
        var counterEl = document.getElementById('cw-counter');
        if (!messageEl || !counterEl) {
            return;
        }

        var val = messageEl.value || '';
        var isAscii = !/[^\x00-\x7F]/.test(val);
        var len = val.length;
        var single = isAscii ? 160 : 70;
        var multi = isAscii ? 153 : 63;
        var seg = len === 0 ? 1 : (len <= single ? 1 : Math.ceil(len / multi));

        counterEl.textContent =
            (isAscii ? 'GSM-7' : 'Unicode') +
            ' \u2022 ' +
            len +
            ' chars \u2022 ' +
            seg +
            ' segment' +
            (seg > 1 ? 's' : '');
    }

    document.addEventListener('DOMContentLoaded', function () {
        var messageEl = document.getElementById('cw-message');
        if (messageEl) {
            messageEl.addEventListener('input', updateCounter);
            updateCounter();
        }

        var scheduleCheckbox = document.getElementById('cw-is-scheduled');
        var scheduleWrap = document.getElementById('cw-sched-wrap');
        if (scheduleCheckbox && scheduleWrap) {
            scheduleCheckbox.addEventListener('change', function () {
                scheduleWrap.style.display = scheduleCheckbox.checked ? 'block' : 'none';
            });
        }
    });
})();
