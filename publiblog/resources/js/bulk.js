// Selección múltiple del listado de artículos y refresco mientras hay una operación en curso.

const form = document.querySelector('[data-bulk]');

if (form) {
    const items = [...form.querySelectorAll('[data-bulk-item]')];
    const page = form.querySelector('[data-bulk-page]');
    const all = form.querySelector('[data-bulk-all]');
    const action = form.querySelector('[data-bulk-action]');
    const submit = form.querySelector('[data-bulk-submit]');
    const count = form.querySelector('[data-bulk-count]');
    const selectAll = form.querySelector('[data-bulk-select-all]');
    const clear = form.querySelector('[data-bulk-clear]');
    const total = parseInt(form.dataset.total, 10);

    const selected = () => (all.disabled ? items.filter((item) => item.checked).length : total);

    const update = () => {
        const checked = items.filter((item) => item.checked).length;
        const n = selected();

        page.checked = checked === items.length;
        page.indeterminate = checked > 0 && checked < items.length;
        count.textContent = n === 0 ? 'Ninguno seleccionado' : `${n} seleccionado${n === 1 ? '' : 's'}${all.disabled ? '' : ' (todos los de este filtro)'}`;
        submit.disabled = n === 0 || action.value === '';
        // «Todos los del filtro» solo tiene sentido con la página entera marcada y más artículos fuera de ella.
        selectAll.hidden = !(all.disabled && checked === items.length && total > items.length);
        clear.hidden = n === 0;
    };

    page.addEventListener('change', () => {
        all.disabled = true;
        items.forEach((item) => (item.checked = page.checked));
        update();
    });

    items.forEach((item) => item.addEventListener('change', () => {
        all.disabled = true;
        update();
    }));

    selectAll.addEventListener('click', () => {
        all.disabled = false;
        update();
    });

    clear.addEventListener('click', () => {
        all.disabled = true;
        items.forEach((item) => (item.checked = false));
        update();
    });

    action.addEventListener('change', update);

    form.addEventListener('submit', (event) => {
        const n = selected();

        if (n === 0 || action.value === '') {
            event.preventDefault();
            return;
        }

        const what = `${n} artículo${n === 1 ? '' : 's'} de ${form.dataset.blog}`;
        const message = {
            publish: `Vas a PUBLICAR ${what}.`,
            draft: `Vas a PASAR A BORRADOR ${what}: dejarán de verse en la web.`,
            delete: `Vas a ELIMINAR ${what}: se quitan de la web y del panel. Desde el panel no se puede deshacer.`,
        }[action.value];

        if (!window.confirm(`${message}\n\n¿Continuar?`)) {
            event.preventDefault();
            return;
        }

        submit.disabled = true; // evita enviarlo dos veces
    });

    // Al volver con el botón «atrás» el navegador puede recuperar casillas marcadas.
    window.addEventListener('pageshow', update);
    update();
}

if (document.querySelector('[data-autorefresh]')) {
    // Recargar borraría la selección: solo se hace si no hay nada marcado.
    setInterval(() => {
        if (!document.querySelector('[data-bulk-item]:checked')) {
            window.location.reload();
        }
    }, 5000);
}
