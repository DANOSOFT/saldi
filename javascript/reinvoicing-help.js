// 20261205 CDX/ASR Open setting explanations on hover/focus; pin by click, dismiss with Escape or outside click.
(() => {
    const helpItems = Array.from(document.querySelectorAll('.ri-help'));
    const closeAll = () => helpItems.forEach(help => {
        help.open = false;
        help.dataset.pinned = '';
    });
    helpItems.forEach(help => {
        const trigger = help.querySelector('summary');
        const text = help.querySelector('.ri-help-text');
        const show = () => {
            closeAll();
            help.open = true;
            const rect = trigger.getBoundingClientRect();
            text.dataset.positioned = '';
            text.style.maxHeight = `${window.innerHeight - 32}px`;
            text.style.left = `${Math.max(16, Math.min(rect.left, document.documentElement.clientWidth - text.offsetWidth - 16))}px`;
            const top = rect.bottom + text.offsetHeight <= window.innerHeight - 16
                ? rect.bottom : rect.top - text.offsetHeight;
            text.style.top = `${Math.max(16, top)}px`;
        };
        help.addEventListener('pointerenter', event => {
            if (event.pointerType === 'mouse' && !help.open) {
                show();
            }
        });
        help.addEventListener('pointerleave', () => {
            if (!help.dataset.pinned && !help.contains(document.activeElement)) {
                help.open = false;
            }
        });
        trigger.addEventListener('focus', () => {
            if (!help.open) {
                show();
            }
        });
        trigger.addEventListener('click', event => {
            event.preventDefault();
            if (help.dataset.pinned) {
                closeAll();
            } else {
                show();
                help.dataset.pinned = 'true';
            }
        });
        help.addEventListener('focusout', event => {
            if (!help.contains(event.relatedTarget)) {
                help.open = false;
                help.dataset.pinned = '';
            }
        });
    });
    document.addEventListener('click', event => {
        if (!event.target.closest('.ri-help')) {
            closeAll();
        }
    });
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape') {
            closeAll();
        }
    });
    window.addEventListener('resize', closeAll);
    document.addEventListener('scroll', event => {
        if (!(event.target instanceof Element) || !event.target.closest('.ri-help-text')) {
            closeAll();
        }
    }, true);
})();
