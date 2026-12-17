// A page-shell convenience action, never a second scroll owner.
export function adminScrollToTop() {
    return {
        visible: false,

        init() {
            this.sync();
        },

        sync() {
            const viewportHeight = document.documentElement.clientHeight;
            this.visible = window.scrollY >= Math.max(160, viewportHeight / 2);
            let lift = 0;

            // Keep the floating action away from the table's pagination on
            // the compact shell without adding blank document scroll space.
            const workspace = this.visible && window.matchMedia('(max-width: 63.99rem)').matches
                ? document.querySelector('.fi-main') : null;
            if (workspace) {
                const style = getComputedStyle(this.$el);
                const bottom = viewportHeight - parseFloat(style.insetBlockEnd);
                const top = bottom - parseFloat(style.height);
                const gap = parseFloat(getComputedStyle(document.documentElement).fontSize) / 2;
                for (const pager of workspace.querySelectorAll('.admin-pager, .fi-pagination')) {
                    const rect = pager.getBoundingClientRect();
                    if (rect.height && rect.top < bottom + gap && rect.bottom > top - gap) {
                        lift = Math.max(lift, bottom - rect.top + gap);
                    }
                }
            }

            this.$el.style.translate = lift > 0 ? `0 ${-lift}px` : '';
        },

        returnToTop() {
            if (!this.visible) return;

            // Move keyboard focus to the current page heading before the
            // button disappears. Do not trigger an independent focus scroll.
            const heading = document.querySelector('.fi-main .admin-workspace__title')
                ?? document.querySelector('.fi-main .fi-header-heading');
            if (heading) {
                if (!heading.hasAttribute('tabindex')) heading.tabIndex = -1;
                heading.focus({ preventScroll: true });
            }

            window.scrollTo({
                top: 0,
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'instant' : 'smooth',
            });
        },
    };
}
