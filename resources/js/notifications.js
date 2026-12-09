function notificationState(config = {}) {
    return {
        url: config.url ?? '/notifications',
        readUrl: config.readUrl ?? '/notifications/__notification__/read',
        readAllUrl: config.readAllUrl ?? '/notifications/read-all',
        notifications: [],
        unreadCount: 0,
        hasLoaded: false,
        fetchErrorShown: false,
        timer: null,

        init() {
            this.poll();
            this.timer = setInterval(() => this.poll(), 15000);
        },

        destroy() {
            clearInterval(this.timer);
        },

        async poll() {
            try {
                const { data } = await window.axios.get(this.url);
                const nextUnreadCount = Number(data.unread_count) || 0;

                if (this.hasLoaded && nextUnreadCount > this.unreadCount) {
                    const latestUnread = data.notifications.find((notification) => !notification.is_read);
                    const message = latestUnread
                        ? `${latestUnread.title}: ${latestUnread.message}`
                        : 'Ada notifikasi baru.';

                    window.Alpine.store('toast')?.push(message, 'info');
                }

                this.notifications = data.notifications;
                this.unreadCount = nextUnreadCount;
                this.hasLoaded = true;
                this.fetchErrorShown = false;
            } catch {
                if (!this.fetchErrorShown) {
                    window.Alpine.store('toast')?.error('Notifikasi gagal dimuat. Periksa koneksi lalu coba lagi.');
                    this.fetchErrorShown = true;
                }
            }
        },

        async markAsRead(notification) {
            if (notification.is_read) return;

            await window.axios.post(this.readUrl.replace('__notification__', notification.id));
            notification.is_read = true;
            this.unreadCount = Math.max(0, this.unreadCount - 1);
        },

        async openNotification(notification) {
            try {
                await this.markAsRead(notification);
            } catch {
                window.Alpine.store('toast')?.error('Notifikasi belum berhasil ditandai dibaca.');
            }

            window.location.assign(notification.url ?? '/');
        },

        async markAllAsRead() {
            try {
                await window.axios.post(this.readAllUrl);
                this.notifications = this.notifications.map((notification) => ({
                    ...notification,
                    is_read: true,
                }));
                this.unreadCount = 0;
            } catch {
                window.Alpine.store('toast')?.error('Notifikasi gagal ditandai dibaca.');
            }
        },
    };
}

document.addEventListener('alpine:init', () => {
    window.Alpine.data('notificationBell', (config = {}) => ({
        ...notificationState(config),
        open: false,

        toggle() {
            this.open = !this.open;

            if (this.open) {
                this.poll();
            }
        },
    }));

    window.Alpine.data('customerNotifications', (config = {}) => notificationState(config));
});
