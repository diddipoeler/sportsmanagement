/**
 * Progressive enhancement of the match report lineup.
 * @license GNU General Public License version 2 or later; see LICENSE.txt
 */
(() => {
    'use strict';
    const reveal = () => {
        if (typeof window.matchMedia === 'function' && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            return;
        }
        document.querySelectorAll('[data-jsm-playground-fade-delay]').forEach((root) => {
            const delay = Math.max(0, Math.min(5000, Number(root.dataset.jsmPlaygroundFadeDelay) || 0));
            root.querySelectorAll('[data-jsm-playground-player]').forEach((player, index) => {
                if (typeof player.animate !== 'function') {
                    return;
                }
                // Do not set persistent opacity: the lineup stays visible if animation fails.
                try {
                    player.animate([{opacity: 0}, {opacity: 1}], {
                        duration: 350,
                        delay: (index + 1) * delay,
                        fill: 'backwards'
                    });
                } catch (_) {
                    // Animation is optional.
                }
            });
        });
    };
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', reveal, {once: true});
    } else {
        reveal();
    }
})();
