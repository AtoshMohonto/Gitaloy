(function () {
    'use strict';

    var $ = function (id) { return document.getElementById(id); };
    var base = ($('app-script') || document.body).getAttribute('data-base') || '';
    var store = {
        get: function (key) { try { return localStorage.getItem(key); } catch (e) { return null; } },
        set: function (key, value) { try { localStorage.setItem(key, value); } catch (e) { /* private mode */ } }
    };
    var icons = window.renderIcons || function () {};
    icons();

    /* Reloading after a saved form must not send the form again. */
    if (window.history.replaceState) {
        history.replaceState(null, '', location.href);
    }

    /* ---- Dark or light; the server reads the same cookie, so pages do not flash ---- */
    var root = document.documentElement;
    var themeButton = $('theme-switch');
    var setTheme = function (dark) {
        root.classList.toggle('dark', dark);
        document.querySelector('meta[name="theme-color"]').content = dark ? '#0b1713' : '#064e3b';
        if (themeButton) themeButton.setAttribute('aria-pressed', dark ? 'true' : 'false');
    };
    setTheme(/(?:^|; )theme=dark/.test(document.cookie)); // a page kept on the phone may be older than the choice
    if (themeButton) {
        themeButton.addEventListener('click', function () {
            var dark = !root.classList.contains('dark');
            document.cookie = 'theme=' + (dark ? 'dark' : 'light') + ';path=/;max-age=31536000;samesite=lax' + (location.protocol === 'https:' ? ';secure' : '');
            setTheme(dark);
        });
    }

    /* ---- "Download the app": the browser installs it, or we show how where it cannot ---- */
    var installEvent = null, installButtons = document.querySelectorAll('[data-install]');
    var hideInstall = function () { installButtons.forEach(function (button) { button.classList.add('!hidden'); }); };
    if (window.matchMedia('(display-mode: standalone)').matches || navigator.standalone) hideInstall(); // already the app
    window.addEventListener('beforeinstallprompt', function (event) { event.preventDefault(); installEvent = event; });
    window.addEventListener('appinstalled', hideInstall);
    installButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            if (installEvent) {
                installEvent.prompt();
                installEvent = null; // can be used once
                return;
            }
            var agent = navigator.userAgent, dialog = $('install-help');
            var kind = /iPhone|iPad|iPod/.test(agent) || (/Macintosh/.test(agent) && navigator.maxTouchPoints > 1) ? 'ios' : /Android/.test(agent) ? 'android' : 'desktop';
            dialog.querySelectorAll('[data-for]').forEach(function (list) { list.classList.toggle('hidden', list.getAttribute('data-for') !== kind); });
            dialog.showModal();
        });
    });

    /* ---- Menu drawer on phones ---- */
    var sidebar = $('app-sidebar');
    var openBtn = $('sidebar-open');
    var backdrop = $('sidebar-backdrop');
    if (sidebar && openBtn) {
        var setOpen = function (open) {
            sidebar.classList.toggle('-translate-x-full', !open);
            backdrop.classList.toggle('hidden', !open);
            document.body.classList.toggle('overflow-hidden', open);
            openBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
            if (open) $('sidebar-close').focus();
        };
        openBtn.addEventListener('click', function () { setOpen(true); });
        $('sidebar-close').addEventListener('click', function () { setOpen(false); openBtn.focus(); });
        backdrop.addEventListener('click', function () { setOpen(false); });
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && openBtn.getAttribute('aria-expanded') === 'true') { setOpen(false); openBtn.focus(); }
        });
        window.matchMedia('(min-width: 1024px)').addEventListener('change', function () { setOpen(false); });
    }

    /* ---- Narrow sidebar on computers ---- */
    var toggle = $('sidebar-toggle');
    if (toggle) {
        document.body.classList.toggle('sidebar-collapsed', store.get('gitaloy:sidebar-collapsed') === '1');
        toggle.addEventListener('click', function () {
            var collapsed = document.body.classList.toggle('sidebar-collapsed');
            store.set('gitaloy:sidebar-collapsed', collapsed ? '1' : '0');
        });
    }

    /* ---- Tables become cards on phones: each cell needs its column name ---- */
    document.querySelectorAll('main table:not(.keep-table)').forEach(function (table) {
        if (table.closest('.report-doc')) return;
        var names = Array.prototype.map.call(table.querySelectorAll('thead th'), function (th) { return th.textContent.trim(); });
        if (!names.length) return;
        table.classList.add('card-table');
        table.querySelectorAll('tbody tr').forEach(function (row) {
            Array.prototype.forEach.call(row.cells, function (cell, i) {
                if (cell.colSpan === 1 && names[i]) cell.setAttribute('data-label', names[i]);
            });
        });
    });

    /* ---- One tap, one save ---- */
    document.addEventListener('submit', function (event) {
        var form = event.target;
        if (event.defaultPrevented || form.method !== 'post') return;
        if (form.dataset.sending) { event.preventDefault(); return; }
        form.dataset.sending = '1';
        if ('download' in form.dataset) { // the page stays open while a file is downloaded
            setTimeout(function () { window.dispatchEvent(new Event('pageshow')); }, 5000);
        }
        form.querySelectorAll('button:not([type="button"])').forEach(function (button) { button.classList.add('is-sending'); });
    });
    window.addEventListener('pageshow', function () {
        document.querySelectorAll('form[data-sending]').forEach(function (form) {
            delete form.dataset.sending;
            form.querySelectorAll('.is-sending').forEach(function (button) { button.classList.remove('is-sending'); });
        });
    });

    /* ---- Show or hide a typed password ---- */
    document.querySelectorAll('input[data-peek]').forEach(function (input) {
        var button = document.createElement('button');
        var bn = document.documentElement.lang === 'bn';
        var label = function () { button.textContent = input.type === 'password' ? (bn ? 'পাসওয়ার্ড দেখুন' : 'Show password') : (bn ? 'পাসওয়ার্ড লুকান' : 'Hide password'); };
        button.type = 'button';
        button.className = 'peek-button';
        label();
        button.addEventListener('click', function (event) {
            event.preventDefault();
            input.type = input.type === 'password' ? 'text' : 'password';
            label();
        });
        input.insertAdjacentElement('afterend', button);
    });

    /* ---- Division > district > upazila lists ---- */
    document.querySelectorAll('[data-place-form]').forEach(function (form) {
        var pick = function (name) { return form.querySelector('[data-place="' + name + '"]'); };
        var fill = function (select, rows) {
            select.length = 1;
            rows.forEach(function (row) { select.add(new Option(row.name, row.id)); });
        };
        var load = function (select, query) {
            select.length = 1;
            if (!query) return;
            fetch(base + '/modules/centers/places.php?' + query, { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (data) { fill(select, data); })
                .catch(function () { select.length = 1; });
        };
        pick('division').addEventListener('change', function () {
            pick('upazila').length = 1;
            load(pick('district'), this.value ? 'list=districts&id=' + this.value : '');
        });
        pick('district').addEventListener('change', function () {
            load(pick('upazila'), this.value ? 'list=upazilas&id=' + this.value : '');
        });
    });

    /* ---- Open conversation: asks for new messages while the page is in view ---- */
    var chat = document.querySelector('[data-chat]');
    if (chat) {
        var toEnd = function () { chat.scrollTop = chat.scrollHeight; };
        var asking = false;
        toEnd();
        setInterval(function () {
            if (document.hidden || asking) return;
            asking = true;
            var last = chat.lastElementChild;
            fetch(chat.getAttribute('data-chat') + '&after=' + (last ? last.getAttribute('data-id') : 0), { credentials: 'same-origin' }).then(function (r) {
                return r.ok && !r.redirected ? r.text() : '';
            }).then(function (html) {
                if (html.trim()) { chat.insertAdjacentHTML('beforeend', html); toEnd(); }
            }).catch(function () { /* tried again later */ }).then(function () { asking = false; });
        }, 15000);
    }

    /* ---- The search sign in the header leads to the search box ---- */
    var focusFind = function () { if (location.hash === '#find' && $('find')) $('find').focus(); };
    focusFind();
    window.addEventListener('hashchange', focusFind);

    /* ---- "Write another class": a box opens under the list ---- */
    document.querySelectorAll('select[data-write]').forEach(function (select) {
        var box = select.closest('div').querySelector('input[name="class_name"]');
        select.addEventListener('change', function () {
            box.hidden = select.value !== 'new';
            box.required = !box.hidden;
            if (!box.hidden) box.focus();
        });
    });

    /* ---- One more line in a list of expenses ---- */
    document.querySelectorAll('[data-add-line]').forEach(function (button) {
        button.addEventListener('click', function () {
            var lines = button.parentElement.querySelector('[data-lines]');
            var most = +button.getAttribute('data-add-line');
            if (most && lines.children.length >= most) return;
            var line = lines.lastElementChild.cloneNode(true);
            line.querySelectorAll('input').forEach(function (input) { input.value = ''; });
            lines.append(line);
            line.querySelector('input').focus();
        });
    });

    window.showToast = function (message, type) {
        var root = $('toast-root');
        if (!root) return;
        var item = document.createElement('div');
        item.className = 'toast' + (type === 'error' ? ' toast-error' : '');
        item.textContent = message;
        root.appendChild(item);
        setTimeout(function () { item.remove(); }, 4500);
    };

    /* ---- Attendance saved without internet: waits here and is sent when there is internet ---- */
    var script = $('app-script'), userId = +script.getAttribute('data-user'), bangla = root.lang === 'bn', sending = false;
    window.gitaloyQueue = {
        read: function () { try { return JSON.parse(store.get('gitaloy:queue')) || []; } catch (e) { return []; } },
        write: function (items) { try { localStorage.setItem('gitaloy:queue', JSON.stringify(items)); return true; } catch (e) { return false; } },
        add: function (item) { return this.write(this.read().filter(function (old) { return old.key !== item.key; }).concat(item)); },
        remove: function (key) { this.write(this.read().filter(function (old) { return old.key !== key; })); },
        /* Sends one after another. An item leaves the phone only after the server says it is saved. */
        send: function (loud) {
            var queue = this, items = queue.read().filter(function (item) { return item.user === userId; });
            if (sending || !userId || !items.length) return;
            sending = true;
            var url = base + '/modules/attendance/sync.php', done = 0, failed = 0;
            fetch(url, { credentials: 'same-origin', cache: 'no-store' }).then(function (r) { return r.json(); }).then(function (hello) {
                if (hello.user !== userId) throw new Error('user');
                return items.reduce(function (before, item) {
                    return before.then(function () {
                        return fetch(url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(Object.assign({ csrf: hello.csrf }, item)) });
                    }).then(function (r) { return r.json(); }).then(function (answer) {
                        // Changed on the phone while it was being sent: keep the newer one and send it next time.
                        var now = queue.read().find(function (one) { return one.key === item.key; });
                        if (JSON.stringify(now) !== JSON.stringify(item)) return;
                        if (answer.ok) { queue.remove(item.key); done++; } else { queue.add(Object.assign({}, item, { error: answer.error })); failed++; }
                    });
                }, Promise.resolve());
            }).then(function () {
                if (done) window.showToast(bangla ? 'ফোনে রাখা হাজিরা পাঠানো হয়েছে।' : 'Attendance kept on the phone has been sent.');
                if (failed && loud) window.showToast(bangla ? 'কিছু হাজিরা পাঠানো যায়নি। কারণ তালিকায় লেখা আছে।' : 'Some attendance could not be sent. See the list.', 'error');
            }).catch(function () {
                if (loud) window.showToast(bangla ? 'এখনো ইন্টারনেট নেই, অথবা আবার প্রবেশ করতে হবে।' : 'There is still no internet, or you need to sign in again.', 'error');
            }).then(function () { sending = false; window.dispatchEvent(new Event('gitaloy:queue')); });
        }
    };
    window.addEventListener('online', function () { window.gitaloyQueue.send(false); });
    window.gitaloyQueue.send(false);

    if ('serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', function () {
            navigator.serviceWorker.register(base + '/sw.js').then(function () { return navigator.serviceWorker.ready; }).then(function (worker) {
                if (!script.hasAttribute('data-offline')) return;
                var files = performance.getEntriesByType('resource').map(function (entry) { return entry.name; }).filter(function (name) { return name.indexOf(location.origin + base + '/assets/') === 0; });
                files.push(new URL(script.getAttribute('data-offline'), location.href).href);
                worker.active.postMessage({ type: 'prepare', files: files });
            }).catch(function () { /* the site works without it */ });
        });
        if (!userId && window.caches && navigator.onLine) {
            caches.delete('gitaloy-private'); // signed out: no names stay on the phone
        }
    }
})();
