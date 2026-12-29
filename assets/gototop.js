// Shows the button once the page has been scrolled far enough, and scrolls back up.
(function () {
    'use strict';

    var button = document.querySelector('.gototop');
    if (!button) {
        return;
    }
    var after = parseInt(button.dataset.after, 10) || 0;
    var waiting = false;

    function update() {
        waiting = false;
        // On a page too short to scroll there is nothing to go back from, whatever "after" says.
        button.classList.toggle('is-visible', window.scrollY > 0 && window.scrollY >= after);
    }

    window.addEventListener('scroll', function () {
        if (!waiting) {
            waiting = true;
            window.requestAnimationFrame(update);
        }
    }, {passive: true});
    update();

    button.addEventListener('click', function () {
        var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        window.scrollTo({top: 0, behavior: calm ? 'auto' : 'smooth'});
        // The button is about to disappear: whoever uses the keyboard goes on from the top, too.
        document.body.setAttribute('tabindex', '-1');
        document.body.focus({preventScroll: true});
        document.body.removeAttribute('tabindex');
    });
})();
