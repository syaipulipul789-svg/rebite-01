<div
    x-data="notificationBell({
        url: @js(route('notifications.index')),
        readUrl: @js(route('notifications.read', '__notification__')),
        readAllUrl: @js(route('notifications.read-all')),
    })"
    x-on:click.outside="open = false"
    class="relative"
>
    <button
        type="button"
        x-on:click="toggle()"
        class="relative grid h-10 w-10 place-items-center rounded-xl text-slate-400 transition hover:bg-white/5 hover:text-white"
        aria-label="Buka notifikasi"
        x-bind:aria-expanded="open"
    >
        <x-icon name="bell" class="h-5 w-5" />
        <span
            x-cloak
            x-show="unreadCount > 0"
            class="absolute right-0 top-0 min-w-5 rounded-full bg-rose-500 px-1 text-[10px] font-extrabold leading-5 text-white"
            x-text="unreadCount > 99 ? '99+' : unreadCount"
        ></span>
    </button>

    <div
        x-cloak
        x-show="open"
        x-transition.opacity
        class="absolute right-0 top-12 z-50 w-[min(22rem,calc(100vw-2rem))] overflow-hidden rounded-2xl border border-white/10 bg-ink-900 shadow-2xl"
    >
        <div class="flex items-center justify-between border-b border-white/5 px-4 py-3">
            <h2 class="text-sm font-bold text-white">Notifikasi</h2>
            <button
                type="button"
                x-show="unreadCount > 0"
                x-on:click="markAllAsRead()"
                class="text-xs font-semibold text-brand-300 hover:text-brand-200"
            >Tandai semua dibaca</button>
        </div>

        <div class="max-h-96 overflow-y-auto">
            <template x-if="notifications.length === 0">
                <p class="px-4 py-8 text-center text-sm text-slate-500">Belum ada notifikasi.</p>
            </template>
            <template x-for="notification in notifications" :key="notification.id">
                <a
                    href="#"
                    x-on:click.prevent="openNotification(notification)"
                    class="block border-b border-white/5 px-4 py-3 transition hover:bg-white/5"
                    x-bind:class="notification.is_read ? 'opacity-70' : 'bg-brand-500/5'"
                >
                    <div class="flex items-start gap-2">
                        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full" x-bind:class="notification.is_read ? 'bg-transparent' : 'bg-brand-400'"></span>
                        <span class="min-w-0">
                            <span class="block text-xs font-bold text-white" x-text="notification.title"></span>
                            <span class="mt-1 block text-xs leading-relaxed text-slate-400" x-text="notification.message"></span>
                            <span class="mt-1 block text-[10px] text-slate-600" x-text="notification.created_at"></span>
                        </span>
                    </div>
                </a>
            </template>
        </div>
    </div>
</div>
