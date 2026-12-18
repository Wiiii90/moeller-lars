// Filament owns opening, focus, backdrop and closing. Only release its
// background lock if the mobile drawer settles outside the viewport.
export function adminSidebarRecovery() {
    let dispose;

    return {
        init() {
            const drawer = this.$el.closest('#fi-main-sidebar');
            const sidebar = this.$store.sidebar;
            if (!drawer || !sidebar) return;

            let frame = 0;
            let disposed = false;
            const check = () => {
                if (disposed || frame || !sidebar.isOpenMobile) return;
                frame = requestAnimationFrame(() => {
                    frame = 0;
                    if (!sidebar.isOpenMobile || !drawer.isConnected) return;

                    const motion = drawer.getAnimations().filter((animation) =>
                        Number.isFinite(animation.effect?.getComputedTiming().endTime)
                        && (animation.pending || animation.playState === 'running'));
                    if (motion.length) {
                        Promise.allSettled(motion.map((animation) => animation.finished)).then(check);
                        return;
                    }

                    const rect = drawer.getBoundingClientRect();
                    const visible = rect.right > 0 && rect.left < document.documentElement.clientWidth
                        && rect.width > 0 && getComputedStyle(drawer).visibility === 'visible';
                    if (visible) return;

                    sidebar.close();
                });
            };

            // Also cover a drawer class lost while an already-open sidebar is
            // updated, not just the first frame after opening it.
            const observer = new MutationObserver(check);
            observer.observe(drawer, { attributes: true, attributeFilter: ['class', 'style', 'hidden'] });
            this.$watch('$store.sidebar.isOpenMobile', check);
            check();
            dispose = () => {
                disposed = true;
                observer.disconnect();
                cancelAnimationFrame(frame);
            };
        },

        destroy() {
            dispose?.();
        },
    };
}
