(function () {
    'use strict';

    document.addEventListener('DOMContentLoaded', function () {
        var bell = document.getElementById('notifBell');
        if (!bell) {
            return;
        }

        var badge = document.getElementById('notifBadge');
        var list = document.getElementById('notifList');
        var markAll = document.getElementById('notifMarkAll');
        var token = (document.querySelector('meta[name="csrf-token"]') || {}).content || '';

        function request(url, options) {
            return fetch(url, Object.assign({
                credentials: 'same-origin',
                headers: {
                    'X-CSRF-TOKEN': token,
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json'
                }
            }, options || {})).then(function (response) {
                if (!response.ok) {
                    throw new Error('HTTP ' + response.status);
                }
                return response.json();
            });
        }

        function itemNode(item) {
            var link = document.createElement('button');
            link.type = 'button';
            link.className = 'dropdown-item notif-item' + (item.is_read ? '' : ' notif-unread');
            link.setAttribute('data-id', item.id);

            var title = document.createElement('div');
            title.className = 'notif-title';
            title.textContent = item.title || '';

            var message = document.createElement('div');
            message.className = 'notif-message';
            message.textContent = item.message || '';

            var time = document.createElement('small');
            time.className = 'notif-time';
            time.textContent = item.time || '';

            link.appendChild(title);
            link.appendChild(message);
            link.appendChild(time);
            link.addEventListener('click', function () {
                request(bell.dataset.readUrl + '/' + item.id, { method: 'POST' })
                    .then(load)
                    .catch(load);
            });
            return link;
        }

        function load() {
            return request(bell.dataset.dropdownUrl).then(function (data) {
                if (data.status !== 200) {
                    return;
                }
                badge.textContent = data.unread > 99 ? '99+' : String(data.unread);
                badge.hidden = data.unread === 0;
                list.textContent = '';
                if (!data.notifications.length) {
                    var empty = document.createElement('div');
                    empty.className = 'px-3 py-3 text-muted';
                    empty.textContent = bell.dataset.emptyText || 'No notifications';
                    list.appendChild(empty);
                    return;
                }
                data.notifications.forEach(function (item) {
                    list.appendChild(itemNode(item));
                });
            }).catch(function () {
                list.textContent = '';
                var error = document.createElement('div');
                error.className = 'px-3 py-3 text-muted';
                error.textContent = 'Unable to load notifications';
                list.appendChild(error);
            });
        }

        bell.addEventListener('click', load);
        if (markAll) {
            markAll.addEventListener('click', function () {
                request(bell.dataset.readAllUrl, { method: 'POST' }).then(load).catch(load);
            });
        }

        load();
    });
})();
