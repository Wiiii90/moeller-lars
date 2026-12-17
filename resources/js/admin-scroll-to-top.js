// A page-shell convenience action, never a second scroll owner.
export function adminScrollToTop() {
    return {
        visible: false,

        init() {
            this.sync();
        },

        sync() {
            this.visible = window.scrollY >= Math.max(160, document.documentElement.clientHeight / 2);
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
