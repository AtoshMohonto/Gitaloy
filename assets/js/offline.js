/* The attendance page that works without internet (modules/attendance/offline.php). */
(function () {
    'use strict';
    var $ = function (id) { return document.getElementById(id); };
    var data = JSON.parse($('offline-data').textContent), text = data.text, queue = window.gitaloyQueue;
    var form = $('offline-form'), list = $('offline-students');

    function showQueue() {
        var items = queue.read().filter(function (item) { return item.user === data.user; });
        var box = $('queue-list');
        box.textContent = '';
        items.forEach(function (item) {
            var li = document.createElement('li'), label = document.createElement('span'), button = document.createElement('button');
            li.className = 'flex items-center justify-between gap-3 py-2';
            label.textContent = item.date + ' · ' + item.school + ' · ' + Object.keys(item.students).filter(function (id) { return item.students[id].p; }).length + ' ' + text.present + (item.error ? ' · ' + item.error : '');
            button.type = 'button';
            button.className = 'min-h-[44px] px-3 font-semibold text-rose-700 underline';
            button.textContent = text.remove;
            button.addEventListener('click', function () { if (confirm(text.sure)) { queue.remove(item.key); showQueue(); } });
            li.append(label, button);
            box.append(li);
        });
        if (!items.length) box.innerHTML = '<li class="py-2 text-slate-600"></li>', box.firstChild.textContent = text.none;
        $('queue-send').classList.toggle('hidden', !items.length);
    }
    $('queue-send').addEventListener('click', function () { queue.send(true); });
    window.addEventListener('gitaloy:queue', showQueue);
    showQueue();
    if (!form) return;

    function same() {
        return queue.read().find(function (item) {
            return item.user === data.user && item.center_id === +$('offline-school').value && item.date === $('offline-date').value && item.type === $('offline-type').value;
        });
    }
    function count() { $('offline-count').textContent = list.querySelectorAll('input[type=checkbox]:checked').length; }

    /* Draws the names; a class already waiting on this phone is opened again for changes. */
    function draw() {
        var school = data.schools.find(function (s) { return s.id === +$('offline-school').value; }), old = same();
        list.textContent = '';
        school.students.forEach(function (student) {
            var row = $('offline-row').content.cloneNode(true).firstElementChild, was = old && old.students[student.id] || {};
            row.dataset.id = student.id;
            row.querySelector('[data-name]').textContent = student.name;
            row.querySelector('[data-info]').textContent = student.info;
            row.querySelector('input[type=checkbox]').checked = !!was.p;
            row.querySelector('[data-pranami]').value = was.m || '';
            row.querySelector('[data-rice]').value = was.r || '';
            ['pranami', 'rice'].forEach(function (name) { if (school.hidden.indexOf(name) >= 0) row.querySelector('[data-' + name + ']').closest('label').remove(); });
            if (!data.money) row.querySelector('[data-money]').remove();
            list.append(row);
        });
        if ($('offline-expenses')) $('offline-expenses').hidden = school.hidden.indexOf('expenses') >= 0;
        $('offline-notes').value = old ? old.notes : '';
        form.querySelectorAll('[data-expense]').forEach(function (line, i) {
            var spent = old && old.expenses[i] || {}, boxes = line.querySelectorAll('input, select');
            boxes[0].value = spent.amount || '';
            if (spent.category) boxes[1].value = spent.category;
            boxes[2].value = spent.description || '';
        });
        count();
    }
    var now = new Date();
    $('offline-date').value = [now.getFullYear(), ('0' + (now.getMonth() + 1)).slice(-2), ('0' + now.getDate()).slice(-2)].join('-');
    if (now.getDay() !== 5) $('offline-type').value = 'Weekly';
    ['offline-school', 'offline-date', 'offline-type'].forEach(function (id) { $(id).addEventListener('change', draw); });
    list.addEventListener('change', count);
    draw();

    form.addEventListener('submit', function (event) {
        event.preventDefault();
        var old = same(), students = {}, expenses = [];
        list.querySelectorAll('li').forEach(function (row) {
            var value = function (name) { var box = row.querySelector('[data-' + name + ']'); return box ? +box.value || 0 : 0; };
            students[row.dataset.id] = { p: row.querySelector('input[type=checkbox]').checked, m: value('pranami'), r: value('rice') };
        });
        form.querySelectorAll('[data-expense]').forEach(function (line) {
            var boxes = line.querySelectorAll('input, select');
            expenses.push({ amount: boxes[0].value, category: boxes[1].value, description: boxes[2].value });
        });
        var saved = queue.add({
            key: old ? old.key : 'off-' + Date.now().toString(36) + '-' + Math.random().toString(36).slice(2, 10),
            user: data.user, center_id: +$('offline-school').value, school: $('offline-school').selectedOptions[0].text,
            date: $('offline-date').value, type: $('offline-type').value, notes: $('offline-notes').value, students: students, expenses: expenses
        });
        window.showToast(saved ? text.saved : text.full, saved ? '' : 'error');
        showQueue();
        if (saved) { queue.send(false); window.scrollTo(0, 0); }
    });
})();
