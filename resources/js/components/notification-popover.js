import { getJson, initializeCsrfProtection, postJson } from '../utils/fetch-json';

function updateBadge(root, count) {
    const badge = root.querySelector('[data-notification-popover-badge]');
    const unreadCount = root.querySelector('[data-notification-popover-unread-count]');
    const trigger = root.querySelector('[data-notification-popover-trigger]');

    if (badge) {
        badge.textContent = count > 99 ? '99+' : String(count);
        badge.classList.toggle('hidden', count === 0);
    }
    if (unreadCount) unreadCount.textContent = String(count);
    if (trigger) trigger.setAttribute('aria-label', `通知 (${count} 件未読)`);
}

function renderNotifications(root, data) {
    const list = root.querySelector('[data-notification-popover-items]');
    const empty = root.querySelector('[data-notification-popover-empty]');
    const template = root.querySelector('[data-notification-popover-row-template]');
    if (!list || !empty || !template) return;

    list.replaceChildren();
    empty.textContent = '通知はありません。';
    empty.classList.toggle('hidden', data.notifications.length > 0);

    data.notifications.forEach((notification) => {
        const fragment = template.content.cloneNode(true);
        const row = fragment.querySelector('[data-notification-popover-row]');
        const dot = fragment.querySelector('[data-notification-popover-row-dot]');
        fragment.querySelector('[data-notification-popover-row-title]').textContent = notification.title;
        fragment.querySelector('[data-notification-popover-row-message]').textContent = notification.message;
        fragment.querySelector('[data-notification-popover-row-time]').textContent = notification.created_at;
        dot?.classList.toggle('hidden', !notification.is_unread);
        row?.setAttribute('data-unread', notification.is_unread ? 'true' : 'false');
        row?.addEventListener('click', async (event) => {
            event.preventDefault();
            if (row.getAttribute('aria-disabled') === 'true') return;

            row.setAttribute('aria-disabled', 'true');
            try {
                const result = await postJson(notification.read_url);
                updateBadge(root, result.unread_count);
                window.location.assign(result.redirect_url);
            } catch (error) {
                row.removeAttribute('aria-disabled');
                console.error(error);
            }
        });
        list.append(fragment);
    });

    updateBadge(root, data.unread_count);
}

export function initNotificationPopovers() {
    document.querySelectorAll('[data-notification-popover-root]').forEach((root) => {
        const trigger = root.querySelector('[data-notification-popover-trigger]');
        const panel = root.querySelector('[data-notification-popover-panel]');
        const loading = root.querySelector('[data-notification-popover-loading]');
        const empty = root.querySelector('[data-notification-popover-empty]');
        const tabs = root.querySelectorAll('[data-notification-popover-tab]');
        const markAll = root.querySelector('[data-notification-popover-mark-all]');
        let activeTab = 'all';

        const load = async () => {
            loading?.classList.remove('hidden');
            empty?.classList.add('hidden');
            try {
                await initializeCsrfProtection(root.dataset.csrfCookieUrl);
                const separator = root.dataset.feedUrl.includes('?') ? '&' : '?';
                const data = await getJson(`${root.dataset.feedUrl}${separator}tab=${activeTab}`);
                renderNotifications(root, data);
            } catch (error) {
                if (empty) {
                    empty.textContent = '通知を取得できませんでした。時間をおいて再度お試しください。';
                    empty.classList.remove('hidden');
                }
                console.error(error);
            } finally {
                loading?.classList.add('hidden');
            }
        };

        const close = () => {
            panel?.classList.add('hidden', 'opacity-0', '-translate-y-1');
            if (panel) panel.style.display = 'none';
            trigger?.setAttribute('aria-expanded', 'false');
        };

        trigger?.addEventListener('click', async () => {
            const isOpen = trigger.getAttribute('aria-expanded') === 'true';
            if (isOpen) return close();
            if (panel) panel.style.display = 'flex';
            panel?.classList.remove('hidden');
            requestAnimationFrame(() => panel?.classList.remove('opacity-0', '-translate-y-1'));
            trigger.setAttribute('aria-expanded', 'true');
            await load();
        });

        tabs.forEach((tab) => tab.addEventListener('click', async () => {
            activeTab = tab.dataset.notificationPopoverTab;
            tabs.forEach((item) => item.setAttribute('aria-selected', item === tab ? 'true' : 'false'));
            await load();
        }));

        markAll?.addEventListener('click', async () => {
            if (markAll.disabled) return;
            markAll.disabled = true;
            try {
                const result = await postJson(root.dataset.markAllUrl);
                updateBadge(root, result.unread_count);
                await load();
            } catch (error) {
                console.error(error);
            } finally {
                markAll.disabled = false;
            }
        });

        document.addEventListener('click', (event) => {
            if (!root.contains(event.target)) close();
        });
    });
}
