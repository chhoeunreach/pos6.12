(function() {
    'use strict';
    var labels = document.currentScript.dataset;

    function close(cell) {
        var form = cell && cell.querySelector('.lot-price-form');
        if (!form || form.dataset.saving) return;
        form.remove();
        cell.classList.remove('is-editing');
        cell.querySelector('.lot-price-edit').focus();
    }

    function makeButton(type, name, text) {
        var button = document.createElement('button');
        button.type = type;
        button.className = name;
        button.textContent = text;
        return button;
    }

    function open(button) {
        document.querySelectorAll('.lot-price-cell.is-editing').forEach(close);
        if (document.querySelector('.lot-price-form')) return; // another price is still saving
        var cell = button.closest('.lot-price-cell'), form = document.createElement('form');
        form.className = 'lot-price-form';
        form.noValidate = true;
        var input = document.createElement('input');
        input.type = 'number';
        input.min = '0';
        input.step = 'any';
        input.required = true;
        input.value = button.dataset.price;
        input.setAttribute('aria-label', button.title);
        form.append(input, makeButton('submit', 'lot-price-save', labels.save), makeButton('button', 'lot-price-cancel', labels.cancel));
        if (button.dataset.note) {
            var note = document.createElement('small');
            note.textContent = button.dataset.note;
            form.append(note);
        }
        var error = document.createElement('small');
        error.className = 'lot-price-error';
        error.setAttribute('role', 'alert');
        form.append(error);
        cell.append(form);
        cell.classList.add('is-editing');
        input.focus();
        input.select();
    }

    function setDisabled(form, disabled) {
        form.querySelectorAll('input,button').forEach(function(item) { item.disabled = disabled; });
    }

    function submit(form) {
        if (form.dataset.saving) return;
        var cell = form.closest('.lot-price-cell'), button = cell.querySelector('.lot-price-edit');
        var input = form.querySelector('input'), error = form.querySelector('.lot-price-error');
        error.textContent = '';
        if (!input.checkValidity()) {
            error.textContent = labels.invalid;
            input.focus();
            return;
        }
        if (Number(input.value) === Number(button.dataset.price)) {
            close(cell);
            return;
        }
        form.dataset.saving = '1';
        setDisabled(form, true);
        fetch(button.dataset.url, {
            method: 'PUT',
            credentials: 'same-origin',
            headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': labels.csrf},
            body: JSON.stringify({shown_price: button.dataset.price, price: input.value})
        }).then(function(response) {
            return response.json().catch(function() { return {}; }).then(function(data) {
                if (!response.ok || !data.success) throw new Error(data.message || labels.error);
            });
        }).then(function() {
            delete form.dataset.saving;
            // A page that embeds Lot History can refresh its own figures.
            if (window.parent !== window) window.parent.postMessage({type: 'financial-purchase-cost-updated'}, window.location.origin);
            // The host page cancels this event when it refreshes the table itself.
            if (document.dispatchEvent(new CustomEvent('lot-price-updated', {cancelable: true}))) window.location.reload();
        }).catch(function(failure) {
            delete form.dataset.saving;
            setDisabled(form, false);
            error.textContent = failure instanceof TypeError ? labels.error : failure.message;
            input.focus();
        });
    }

    document.addEventListener('click', function(event) {
        var edit = event.target.closest('.lot-price-edit');
        if (edit) open(edit);
        else if (event.target.closest('.lot-price-cancel')) close(event.target.closest('.lot-price-cell'));
    });
    document.addEventListener('submit', function(event) {
        if (!event.target.matches('.lot-price-form')) return;
        event.preventDefault();
        submit(event.target);
    });
    document.addEventListener('keydown', function(event) {
        if (event.key !== 'Escape' || !event.target.closest || !event.target.closest('.lot-price-form')) return;
        // Capture first, so Escape closes this editor and not the popup around it.
        event.stopPropagation();
        close(event.target.closest('.lot-price-cell'));
    }, true);
})();
