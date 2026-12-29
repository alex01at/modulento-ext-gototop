// Shows every change to the form on the button beside it, before anything is saved.
(function () {
    'use strict';

    var form = document.getElementById('gototop-form');
    var button = document.querySelector('.gototop.is-preview');
    if (!form || !button) {
        return;
    }

    function set(name, value) {
        if (value === null) {
            button.style.removeProperty('--gototop-' + name);
        } else {
            button.style.setProperty('--gototop-' + name, value);
        }
    }

    // The same values Style::css() makes of what is saved, within the limits of each field.
    function number(name) {
        var field = form.elements[name];
        var value = Number(field.value);
        if (field.value === '' || isNaN(value)) {
            value = Number(field.defaultValue);
        }
        return Math.min(Number(field.max), Math.max(Number(field.min), Math.round(value)));
    }

    function update() {
        var own = !form.elements.theme_colours.checked;
        var shape = form.elements.shape.value;
        button.className = 'gototop is-preview is-visible is-' + shape + ' at-' + form.elements.position.value + (form.elements.shadow.checked ? ' has-shadow' : '');
        ['side', 'bottom', 'size', 'radius', 'border'].forEach(function (name) {
            set(name, number(name) + 'px');
        });
        set('icon', number('icon_size') + '%');
        set('opacity', String(number('opacity') / 100));
        set('border-colour', form.elements.border_colour.value);
        set('background', own ? form.elements.background.value : null);
        set('colour', own ? form.elements.colour.value : null);
        set('hover-background', own ? form.elements.hover_background.value : null);
        set('hover-colour', own ? form.elements.hover_colour.value : null);
        Array.prototype.forEach.call(button.querySelectorAll('[data-icon]'), function (icon) {
            icon.setAttribute('class', icon.dataset.icon === form.elements.icon.value ? '' : 'is-off');
        });
        // Only what has an effect with the present choice.
        form.querySelector('[data-only="own-colours"]').hidden = !own;
        form.querySelector('[data-only="rounded"]').hidden = shape !== 'rounded';
        form.querySelector('[data-only="border"]').hidden = shape === 'plain';
    }

    form.addEventListener('input', update);
    form.addEventListener('change', update);
    update();
})();
