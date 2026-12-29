/*
 * Editor del constructor visual. El estado es el diseño (el mismo JSON que valida App\Builder\Sanitizer); la vista
 * previa la genera el servidor y se muestra en un iframe sin permiso para ejecutar scripts, sobre el que el editor
 * pone la selección y el arrastre.
 */
import '../css/builder.css';

const boot = JSON.parse(document.getElementById('pb-boot').textContent);
const { schema, urls } = boot;
const csrf = document.querySelector('meta[name="csrf-token"]').content;

const $ = (selector, root = document) => root.querySelector(selector);
const side = $('[data-side]');
const frame = $('[data-frame]');
const canvas = $('[data-canvas]');
const dialog = $('[data-dialog]');

const DEVICE_LABELS = { desktop: 'Escritorio', tablet: 'Tablet', mobile: 'Móvil' };
const KIND_LABELS = { section: 'Sección', column: 'Columna', widget: 'Bloque' };
// Modo página: se edita una página suelta (/blog/{dirección}/) con los mismos bloques; sus datos viajan en design.meta.
const PAGE = boot.mode === 'page';
const TABS = PAGE ? { page: 'Contenido', settings: 'Ajustes de la página' } : { ...schema.templates, theme: 'Estilos globales' };
const NO_TEMPLATE = ['theme', 'settings'];

/* ---------- utilidades ---------- */

// PHP escribe como [] un objeto vacío: en un array, las claves con nombre se perderían al guardar.
const object = (value) => (value && !Array.isArray(value) ? value : {});

function repair(design) {
    design.theme = object(design.theme);
    if (PAGE) design.meta = object(design.meta);

    for (const name of PAGE ? [schema.pageTemplate] : Object.keys(schema.templates)) {
        design.templates[name] = object(design.templates[name]);
        design.templates[name].sections ??= [];

        for (const section of design.templates[name].sections) {
            section.columns.forEach((c) => { c.widgets ??= []; });

            for (const node of [section, ...section.columns, ...section.columns.flatMap((c) => c.widgets)]) {
                node.style = object(node.style);
                node.style.desktop = object(node.style.desktop);
                node.style.tablet = object(node.style.tablet);
                node.style.mobile = object(node.style.mobile);
                node.settings = object(node.settings);
                node.advanced = object(node.advanced);
            }
        }
    }

    return design;
}

const newId = () => 'n' + Array.from(crypto.getRandomValues(new Uint8Array(5)), (b) => b.toString(16).padStart(2, '0')).join('');
const clone = (value) => JSON.parse(JSON.stringify(value));

function base64(text) {
    const bytes = new TextEncoder().encode(text);
    let binary = '';

    for (let i = 0; i < bytes.length; i += 0x8000) {
        binary += String.fromCharCode(...bytes.subarray(i, i + 0x8000));
    }

    return btoa(binary);
}

function el(tag, props = {}, ...children) {
    const node = document.createElement(tag);

    for (const [key, value] of Object.entries(props)) {
        if (key.startsWith('on')) node.addEventListener(key.slice(2), value);
        else if (key === 'class') node.className = value;
        else if (typeof value === 'boolean') node[key] = value;
        else node.setAttribute(key, value);
    }

    node.append(...children.filter((c) => c !== null && c !== undefined && c !== false));

    return node;
}

const button = (text, onclick, props = {}) => el('button', { type: 'button', onclick, ...props }, text);

async function api(url, method, body) {
    const form = body instanceof FormData;
    const response = await fetch(url, {
        method,
        headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json', ...(form ? {} : { 'Content-Type': 'application/json' }) },
        body: form ? body : JSON.stringify(body),
    });
    const data = await response.json().catch(() => ({}));

    if (!response.ok) {
        const fallback = response.status === 419 ? 'La sesión caducó: recarga la página.' : `El servidor respondió con un error (${response.status}).`;
        const error = new Error(data.message || fallback);
        error.data = data;
        throw error;
    }

    return data;
}

/* ---------- estado ---------- */

const state = {
    design: repair(clone(boot.design)),
    lockVersion: boot.lockVersion,
    tab: PAGE ? 'page' : 'post',
    page: 'post',
    article: '',
    category: '',
    device: 'desktop',
    selected: null,
    sidePanel: 'blocks',
    settingsTab: 'content',
    saved: '',
    problems: [],
};

state.saved = JSON.stringify(state.design);

let undoStack = [];
let redoStack = [];
let lastEdit = { key: null, time: 0 };

const isDirty = () => JSON.stringify(state.design) !== state.saved;
const template = () => (NO_TEMPLATE.includes(state.tab) ? null : state.design.templates[state.tab]);
const previewPage = () => (state.tab === 'post' ? 'post' : state.tab === 'archive' ? 'archive' : state.page);

function say(message, error = false) {
    const status = $('[data-status]');
    status.textContent = message;
    status.className = 'bx-status' + (error ? ' is-error' : '');
}

function refreshToolbar() {
    $('[data-undo]').disabled = !undoStack.length;
    $('[data-redo]').disabled = !redoStack.length;
    $('[data-save]').disabled = !isDirty();
    say(isDirty() ? 'Cambios sin guardar' : '');
}

/** Todo cambio del diseño pasa por aquí. Los cambios seguidos del mismo campo cuentan como un solo paso. */
function mutate(change, { key = null, panel = true } = {}) {
    const before = JSON.stringify(state.design);
    change();

    if (JSON.stringify(state.design) === before) return;

    const now = Date.now();

    if (!(key && lastEdit.key === key && now - lastEdit.time < 900)) {
        undoStack.push(before);
        if (undoStack.length > 100) undoStack.shift();
        redoStack = [];
    }

    lastEdit = { key, time: now };
    refreshToolbar();
    if (panel) renderSide();
    renderCanvas();
}

function travel(from, to) {
    if (!from.length) return;
    to.push(JSON.stringify(state.design));
    state.design = JSON.parse(from.pop());
    lastEdit = { key: null, time: 0 };
    if (!find(state.selected)) state.selected = null;
    refreshToolbar();
    renderSide();
    renderCanvas();
}

/* ---------- árbol ---------- */

function find(id) {
    const sections = template()?.sections ?? [];

    for (const [si, section] of sections.entries()) {
        if (section.id === id) return { kind: 'section', node: section, list: sections, index: si, section };

        for (const [ci, column] of section.columns.entries()) {
            if (column.id === id) return { kind: 'column', node: column, list: section.columns, index: ci, section, column };

            for (const [wi, widget] of column.widgets.entries()) {
                if (widget.id === id) return { kind: 'widget', node: widget, list: column.widgets, index: wi, section, column };
            }
        }
    }

    return null;
}

const emptyStyle = () => ({ desktop: {}, tablet: {}, mobile: {} });
const defaults = (fields) => Object.fromEntries(Object.entries(fields).map(([key, f]) => [key, clone(f.default ?? '')]));

const newWidget = (type) => ({ id: newId(), type, settings: defaults(schema.widgets[type].fields), style: emptyStyle(), advanced: defaults(schema.advanced) });

function newColumn(width) {
    const column = { id: newId(), settings: {}, style: emptyStyle(), advanced: defaults(schema.advanced), widgets: [] };
    if (width) column.style.desktop.width = width;
    return column;
}

function newSection(widths) {
    return {
        id: newId(),
        settings: defaults(schema.section),
        style: { desktop: { paddingTop: '24px', paddingBottom: '24px' }, tablet: {}, mobile: {} },
        advanced: defaults(schema.advanced),
        columns: widths.map(newColumn),
    };
}

function addSection(widths) {
    const sections = template().sections;
    const current = state.selected ? find(state.selected) : null;
    const section = newSection(widths);

    mutate(() => {
        sections.splice(current ? sections.indexOf(current.section) + 1 : sections.length, 0, section);
        state.selected = section.id;
    });
}

/** Inserta un bloque (nuevo o movido) en una columna; sin columna, donde esté la selección o al final. */
function placeWidget(widget, columnId = null, index = null) {
    let target = columnId ? find(columnId) : null;

    if (!target) {
        const current = state.selected ? find(state.selected) : null;

        if (current?.kind === 'widget') {
            target = find(current.column.id);
            index = current.index + 1;
        } else if (current?.kind === 'column') {
            target = current;
        } else {
            let section = current?.section ?? template().sections.at(-1);

            if (!section) {
                section = newSection([undefined]);
                template().sections.push(section);
            }

            target = find(section.columns.at(-1).id);
        }
    }

    const list = target.node.widgets;

    if (list.length >= schema.limits.widgets) return;

    list.splice(index ?? list.length, 0, widget);
    state.selected = widget.id;
}

function addWidget(type, columnId, index) {
    mutate(() => placeWidget(newWidget(type), columnId, index));
}

function moveWidget(id, columnId, index) {
    mutate(() => {
        const from = find(id);
        if (!from) return;
        if (columnId === from.column.id && index !== null && index > from.index) index -= 1;
        const [widget] = from.list.splice(from.index, 1);
        placeWidget(widget, columnId, index);
    });
}

function shift(id, step) {
    mutate(() => {
        const found = find(id);
        const target = found.index + step;

        if (target >= 0 && target < found.list.length) {
            found.list.splice(found.index, 1);
            found.list.splice(target, 0, found.node);
            return;
        }

        // Un bloque que llega al borde de su columna salta a la columna o sección contigua.
        if (found.kind !== 'widget') return;
        const columns = template().sections.flatMap((s) => s.columns);
        const next = columns[columns.indexOf(found.column) + step];
        if (!next) return;
        found.list.splice(found.index, 1);
        next.widgets.splice(step < 0 ? next.widgets.length : 0, 0, found.node);
    });
}

function renumber(node) {
    node.id = newId();
    node.columns?.forEach(renumber);
    node.widgets?.forEach(renumber);
}

function duplicate(id) {
    mutate(() => {
        const found = find(id);
        const limit = { section: schema.limits.sections, column: schema.limits.columns, widget: schema.limits.widgets }[found.kind];
        if (found.list.length >= limit) return;
        const copy = clone(found.node);
        renumber(copy);
        found.list.splice(found.index + 1, 0, copy);
        state.selected = copy.id;
    });
}

function remove(id) {
    mutate(() => {
        const found = find(id);

        if (found.kind === 'column' && found.list.length === 1) {
            const sections = template().sections;
            sections.splice(sections.indexOf(found.section), 1);
        } else {
            found.list.splice(found.index, 1);
        }

        state.selected = null;
    });
}

function select(id) {
    if (state.selected === (id ?? null)) return;
    state.selected = id ?? null;
    state.settingsTab = 'content';
    renderSide();
    side.scrollTop = 0;
    decorate();
}

/* ---------- panel lateral ---------- */

function nodeName(kind, node) {
    return kind === 'widget' ? schema.widgets[node.type].label : KIND_LABELS[kind];
}

function renderSide() {
    const scroll = side.scrollTop;
    side.replaceChildren();

    if (state.problems.length) {
        side.append(el('div', { class: 'bx-warn' }, 'Antes de publicar:', el('ul', {}, ...state.problems.map((p) => el('li', {}, p)))));
    }

    if (state.tab === 'theme') {
        renderTheme();
    } else if (state.tab === 'settings') {
        renderPageSettings();
    } else if (state.selected && find(state.selected)) {
        renderSettings(find(state.selected));
    } else {
        state.selected = null;
        renderLibrary();
    }

    side.scrollTop = scroll;
}

function subtabs(items, current, onpick) {
    return el('div', { class: 'bx-subtabs' }, ...Object.entries(items).map(([key, label]) => button(label, () => onpick(key), { class: key === current ? 'is-on' : '' })));
}

const PRESETS = [
    ['Una columna', [undefined], [1]],
    ['Dos columnas', ['50%', '50%'], [1, 1]],
    ['Tres columnas', ['33.33%', '33.33%', '33.33%'], [1, 1, 1]],
    ['Estrecha y ancha', ['30%', '70%'], [3, 7]],
    ['Ancha y estrecha', ['70%', '30%'], [7, 3]],
];

function renderLibrary() {
    side.append(subtabs({ blocks: 'Bloques', tree: 'Estructura' }, state.sidePanel, (key) => { state.sidePanel = key; renderSide(); }));

    if (state.sidePanel === 'tree') {
        side.append(tree());
        return;
    }

    side.append(el('h3', {}, 'Nueva sección'));
    side.append(el('div', { class: 'bx-presets' }, ...PRESETS.map(([title, widths, shapes]) => {
        const preset = button('', () => addSection(widths), { title, 'aria-label': title });
        preset.append(...shapes.map((flex) => el('i', { style: `flex:${flex}` })));
        return preset;
    })));

    const groups = {};

    for (const [type, widget] of Object.entries(schema.widgets)) {
        if (widget.in.includes(state.tab)) (groups[widget.group] ??= []).push([type, widget]);
    }

    for (const [group, widgets] of Object.entries(groups)) {
        side.append(el('h3', {}, group));
        side.append(el('div', { class: 'bx-palette' }, ...widgets.map(([type, widget]) => button(widget.label, () => addWidget(type), {
            draggable: 'true',
            'data-widget': type,
            ondragstart: (e) => { drag = { type }; e.dataTransfer.setData('text/plain', type); e.dataTransfer.effectAllowed = 'copy'; },
            ondragend: endDrag,
        }))));
    }
}

function tree() {
    const item = (node, label, children = []) => el('li', {},
        button(label, () => select(node.id), { class: state.selected === node.id ? 'is-on' : '' }),
        children.length ? el('ul', {}, ...children) : null);

    const sections = template().sections.map((section, i) => item(section, `Sección ${i + 1}`,
        section.columns.map((column, c) => item(column, `Columna ${c + 1}`,
            column.widgets.map((widget) => item(widget, schema.widgets[widget.type].label))))));

    return sections.length ? el('ul', { class: 'bx-tree' }, ...sections) : el('p', { class: 'bx-note' }, 'Todavía no hay secciones.');
}

function renderSettings({ kind, node, section, column }) {
    side.append(el('div', { class: 'bx-head' }, el('strong', {}, nodeName(kind, node)), button('✕', () => select(null), { title: 'Cerrar (Esc)' })));
    side.append(el('div', { class: 'bx-row', style: 'flex-wrap:wrap;margin-bottom:10px' },
        button('Subir', () => shift(node.id, -1)),
        button('Bajar', () => shift(node.id, 1)),
        button('Duplicar', () => duplicate(node.id)),
        button('Eliminar', () => remove(node.id), { class: 'bx-danger' }),
        kind === 'widget' ? button('Su columna', () => select(column.id)) : null,
        kind !== 'section' ? button('Su sección', () => select(section.id)) : null));
    side.append(subtabs({ content: 'Contenido', style: 'Estilo', advanced: 'Avanzado' }, state.settingsTab, (key) => { state.settingsTab = key; renderSide(); }));

    if (state.settingsTab === 'content') renderContent(kind, node);
    else if (state.settingsTab === 'style') renderStyle(node);
    else renderFields(schema.advanced, node.advanced, `${node.id}.advanced`);
}

function renderContent(kind, node) {
    if (kind === 'widget') {
        const fields = schema.widgets[node.type].fields;

        if (!Object.keys(fields).length) {
            side.append(el('p', { class: 'bx-note' }, (PAGE ? 'Este bloque toma su contenido de los datos de la página. Ajusta su aspecto en «Estilo».' : 'Este bloque toma su contenido del artículo. Ajusta su aspecto en «Estilo».')));
        }

        renderFields(fields, node.settings, `${node.id}.settings`);
        return;
    }

    if (kind === 'column') {
        side.append(el('p', { class: 'bx-note' }, `Ancho en ${DEVICE_LABELS[state.device].toLowerCase()}. En móvil las columnas se apilan salvo que indiques otro ancho.`));
        side.append(styleField('width', node));
        return;
    }

    renderFields(schema.section, node.settings, `${node.id}.settings`);
    side.append(el('h3', {}, 'Columnas'));

    node.columns.forEach((column, i) => {
        side.append(el('div', { class: 'bx-row', style: 'margin-bottom:6px' },
            el('span', {}, `${i + 1}`),
            el('input', {
                type: 'text', value: column.style.desktop.width ?? '', placeholder: 'ancho (%)', style: 'width:100%;min-width:0;border:1px solid #d1d5db;border-radius:6px;padding:4px 8px',
                oninput: (e) => mutate(() => setOrDelete(column.style.desktop, 'width', e.target.value.trim()), { key: `${column.id}.width`, panel: false }),
            }),
            button('Editar', () => select(column.id)),
            button('✕', () => remove(column.id), { class: 'bx-danger', title: 'Eliminar columna' })));
    });

    side.append(button('Añadir columna', () => mutate(() => {
        node.columns.push(newColumn());
        node.columns.forEach((c) => delete c.style.desktop.width);
    }), { disabled: node.columns.length >= schema.limits.columns }));
}

function setOrDelete(target, key, value) {
    if (value === '' || value === null) delete target[key];
    else target[key] = value;
}

function renderStyle(node) {
    side.append(el('p', { class: 'bx-note' }, `Editando: ${DEVICE_LABELS[state.device]}. `
        + (state.device === 'desktop' ? 'Tablet y móvil heredan estos valores si no los cambias.' : 'Lo que dejes vacío se hereda del escritorio.')));
    const groups = {};

    for (const [key, definition] of Object.entries(schema.styles)) (groups[definition.group] ??= []).push(key);

    for (const [group, keys] of Object.entries(groups)) {
        side.append(el('h3', {}, group));
        keys.forEach((key) => side.append(styleField(key, node)));
    }
}

function styleField(key, node) {
    const values = node.style[state.device];
    const set = (value) => mutate(() => setOrDelete(values, key, value), { key: `${node.id}.${state.device}.${key}`, panel: false });

    return control(schema.styles[key], values[key] ?? '', set, true);
}

function renderFields(fields, values, prefix) {
    for (const [key, definition] of Object.entries(fields)) {
        const set = (value) => mutate(() => { values[key] = value; }, { key: `${prefix}.${key}`, panel: false });
        side.append(control(definition, values[key] ?? definition.default ?? '', set));
    }
}

/** El control de un campo según su tipo. `optional`: la opción vacía de un desplegable significa «heredar». */
function control(definition, value, set, optional = false) {
    const { type, label } = definition;
    const wrap = (...children) => el('label', { class: 'bx-field' }, el('span', {}, label), ...children);
    const input = (props = {}) => {
        const node = el('input', { type: 'text', oninput: (e) => set(e.target.value), ...props });
        node.value = String(value);
        return node;
    };

    if (type === 'bool') {
        return el('label', { class: 'bx-check' }, el('input', { type: 'checkbox', checked: !!value, onchange: (e) => set(e.target.checked) }), label);
    }

    if (type === 'select' || type === 'enum') {
        const select = el('select', { onchange: (e) => set(e.target.value) },
            optional ? el('option', { value: '' }, '— sin cambiar —') : null,
            ...Object.entries(definition.options).map(([k, text]) => el('option', { value: k }, text)));
        select.value = String(value);
        return wrap(select);
    }

    if (type === 'number' && definition.min !== undefined) {
        return wrap(input({ type: 'number', min: definition.min, max: definition.max, oninput: (e) => e.target.value !== '' && set(Number(e.target.value)) }));
    }

    if (['textarea', 'rich', 'code', 'css'].includes(type)) {
        const area = el('textarea', { class: type === 'code' || type === 'css' ? 'is-code' : '', spellcheck: 'false', oninput: (e) => set(e.target.value) });
        area.value = value;
        return wrap(area);
    }

    if (type === 'urls') {
        const area = el('textarea', { spellcheck: 'false', onchange: (e) => set(e.target.value.split('\n').map((u) => u.trim()).filter(Boolean)) });
        area.value = (value || []).join('\n');
        return wrap(area);
    }

    if (type === 'color') {
        const text = input({ placeholder: 'heredado', oninput: (e) => { picker.classList.toggle('is-unset', !e.target.value); set(e.target.value); } });
        const picker = el('input', {
            type: 'color',
            class: value ? '' : 'is-unset',
            oninput: (e) => { e.target.classList.remove('is-unset'); text.value = e.target.value; set(e.target.value); },
        });
        picker.value = /^#[0-9a-f]{6}$/i.test(value) ? value : '#000000';
        return wrap(el('span', { class: 'bx-row' }, picker, text));
    }

    if (type === 'image') {
        const text = input({ placeholder: 'https://… o /ruta' });
        const file = el('input', {
            type: 'file', accept: 'image/jpeg,image/png,image/webp', hidden: true,
            onchange: async (e) => {
                const body = new FormData();
                body.append('image', e.target.files[0]);

                try {
                    say('Subiendo imagen…');
                    const { url } = await api(urls.media, 'POST', body);
                    text.value = url;
                    set(url);
                } catch (error) {
                    say(error.message, true);
                }
            },
        });
        return el('div', { class: 'bx-field' }, el('span', {}, label), el('span', { class: 'bx-row' }, text, button('Subir', () => file.click())), file);
    }

    if (type === 'links') return linksControl(label, value, set);

    const placeholder = type === 'length' ? 'p. ej. 24px, 2rem, 80%' : type === 'font' ? "p. ej. 'Poppins', sans-serif" : '';

    return wrap(input(placeholder ? { placeholder } : {}));
}

function linksControl(label, links, set) {
    const list = clone(links || []);
    const box = el('div', { class: 'bx-field' }, el('span', {}, label));
    const save = () => set(clone(list));
    const redraw = () => { save(); renderSide(); };

    list.forEach((link, i) => {
        const field = (key, placeholder) => {
            const node = el('input', { type: 'text', placeholder, oninput: (e) => { link[key] = e.target.value; save(); } });
            node.value = link[key];
            return node;
        };

        box.append(el('div', { class: 'bx-link' },
            field('label', 'Texto'),
            field('url', 'Dirección'),
            el('div', { class: 'bx-row' },
                button('↑', () => { if (i > 0) { list.splice(i - 1, 0, list.splice(i, 1)[0]); redraw(); } }),
                button('↓', () => { if (i < list.length - 1) { list.splice(i + 1, 0, list.splice(i, 1)[0]); redraw(); } }),
                button('Quitar', () => { list.splice(i, 1); redraw(); }, { class: 'bx-danger' }))));
    });

    box.append(button('Añadir enlace', () => { list.push({ label: 'Enlace', url: '/' }); redraw(); }));

    return box;
}

/** Dirección pública de la página: la publicada, o la que tendría con la dirección que se está escribiendo. */
const pageUrl = () => (boot.live ? boot.pageUrl : `${boot.pageBase}${state.design.meta?.slug || 'direccion'}/`);

/** Título, dirección y datos para buscadores de la página que se edita. */
function renderPageSettings() {
    const meta = state.design.meta;
    const set = (key) => (value) => mutate(() => { meta[key] = value; }, { key: `meta.${key}`, panel: false });

    side.append(el('div', { class: 'bx-head' }, el('strong', {}, 'Ajustes de la página')));
    side.append(control({ type: 'text', label: 'Título de la página' }, meta.title ?? '', set('title')));

    if (boot.live) {
        side.append(el('label', { class: 'bx-field' }, el('span', {}, 'Dirección'), el('input', { type: 'text', disabled: true, value: boot.pageUrl })));
        side.append(el('p', { class: 'bx-note' }, 'La dirección no se puede cambiar mientras la página está en la web: la antigua quedaría en un 404. Para otra dirección, duplica la página o retírala antes.'));
    } else {
        side.append(control({ type: 'text', label: 'Dirección (después de /blog/)' }, meta.slug ?? '', set('slug')));
        side.append(el('p', { class: 'bx-note' }, `Quedará en ${pageUrl()}. Solo minúsculas, números y guiones; al guardar se corrige.`));
    }

    side.append(el('h3', {}, 'Buscadores'));
    side.append(control({ type: 'text', label: 'Título para buscadores (opcional)' }, meta.meta_title ?? '', set('meta_title')));
    side.append(control({ type: 'textarea', label: 'Descripción para buscadores (opcional)' }, meta.meta_description ?? '', set('meta_description')));
    side.append(control({ type: 'bool', label: 'No mostrar esta página en buscadores (noindex)' }, !!meta.noindex, set('noindex')));
    side.append(el('p', { class: 'bx-note' }, 'Sin título o descripción propios se usan el título de la página y el principio de su texto. Una página con noindex tampoco entra en el sitemap.'));
}

function renderTheme() {
    side.append(el('div', { class: 'bx-head' }, el('strong', {}, 'Estilos globales')));
    side.append(el('p', { class: 'bx-note' }, 'Lo que dejes vacío se toma de las hojas de estilo de la web.'));
    side.append(button('Importar desde una página de la web…', openImport, { class: 'bx-primary', style: 'margin-bottom:12px' }));
    renderFields(schema.theme, state.design.theme, 'theme');
}

/* ---------- vista previa ---------- */

let renderTimer = null;
let renderSequence = 0;
let headSignature = null;
let drag = null;
let detectHeader = false;

function renderCanvas(delay = 250) {
    clearTimeout(renderTimer);
    renderTimer = setTimeout(loadCanvas, delay);
}

async function loadCanvas() {
    const sequence = ++renderSequence;

    try {
        const { html } = await api(urls.preview, 'POST', PAGE ? { payload: base64(JSON.stringify(state.design)) } : {
            payload: base64(JSON.stringify(state.design)),
            active: state.tab === 'theme' ? 'header' : state.tab,
            page: previewPage(),
            article: state.article || null,
            category: state.category || null,
        });

        if (sequence === renderSequence) show(html);
    } catch (error) {
        say('No se pudo generar la vista previa: ' + error.message, true);
    }
}

function show(html) {
    const next = new DOMParser().parseFromString(html, 'text/html');
    const signature = [...next.head.querySelectorAll('link[rel=stylesheet]')].map((n) => n.getAttribute('href')).join('|');
    const doc = frame.contentDocument;

    // Si las hojas de la web no cambian, solo se sustituye el contenido: sin parpadeo y sin perder el scroll.
    if (doc?.body?.dataset.pbReady && signature === headSignature) {
        const style = doc.head.querySelector('style:not([data-pb-editor])');
        const fresh = next.head.querySelector('style');
        if (style && fresh) style.textContent = fresh.textContent;
        doc.body.className = next.body.className;
        doc.body.innerHTML = next.body.innerHTML;
        decorate();
        return;
    }

    const scroll = frame.contentWindow?.scrollY ?? 0;
    headSignature = signature;
    frame.onload = () => {
        wire(frame.contentDocument);
        frame.contentWindow.scrollTo(0, scroll);
        reserveFixedHeader();
    };

    // Las rutas de la web del cliente (/styles.css, /assets/…) se resuelven contra su dominio.
    const base = next.createElement('base');
    base.href = boot.baseUrl;
    next.head.prepend(base);
    frame.srcdoc = '<!DOCTYPE html>' + next.documentElement.outerHTML;
}

const EDITOR_CSS = `
[data-pb-node]{outline:1px dashed transparent;outline-offset:-1px;cursor:pointer}
[data-pb-node]:hover{outline-color:#818cf8}
[data-pb-node].pb-selected{outline:2px solid #4f46e5}
[data-pb-kind=column]{min-height:40px}
[data-pb-kind=column]:empty::after{content:'Arrastra un bloque aquí';display:block;padding:12px;border:1px dashed #a5b4fc;border-radius:8px;color:#6366f1;font:12px system-ui;text-align:center}
.pb-empty{padding:12px;border:1px dashed #a5b4fc;border-radius:8px;color:#6366f1;font:12px system-ui;text-align:center}
.pb-bar{position:absolute!important;z-index:2147483000;display:flex!important;gap:2px;align-items:center;padding:3px;border-radius:6px;background:#4f46e5;font:12px system-ui;color:#fff;box-shadow:0 4px 12px rgba(0,0,0,.2)}
.pb-bar span{padding:0 6px;white-space:nowrap}
.pb-bar button{all:unset;cursor:pointer;padding:2px 7px;border-radius:4px;color:#fff}
.pb-bar button:hover{background:#3730a3}
.pb-drop{position:absolute!important;z-index:2147483001;height:4px;border-radius:2px;background:#f59e0b;pointer-events:none}
`;

function wire(doc) {
    const style = doc.createElement('style');
    style.dataset.pbEditor = '1';
    style.textContent = EDITOR_CSS;
    doc.head.append(style);
    doc.body.dataset.pbReady = '1';

    doc.addEventListener('click', (event) => {
        if (event.target.closest('.pb-bar')) return;
        event.preventDefault();
        const node = event.target.closest('[data-pb-node]');

        if (node && state.tab === 'settings') {
            state.tab = 'page';
            renderTabs();
        }

        if (node) select(node.dataset.pbNode);
        else if (!NO_TEMPLATE.includes(state.tab)) select(null);
    }, true);

    doc.addEventListener('submit', (event) => event.preventDefault(), true);
    doc.addEventListener('keydown', shortcuts);

    doc.addEventListener('dragstart', (event) => {
        const widget = event.target.closest?.('[data-pb-kind=widget]');

        if (!widget) {
            event.preventDefault();
            return;
        }

        drag = { id: widget.dataset.pbNode };
        event.dataTransfer.setData('text/plain', drag.id);
        event.dataTransfer.effectAllowed = 'move';
    });
    doc.addEventListener('dragover', (event) => {
        if (!drag) return;
        const target = dropTarget(event);
        marker(doc, target);
        if (target) event.preventDefault();
    });
    doc.addEventListener('dragleave', (event) => { if (!event.relatedTarget) marker(doc, null); });
    doc.addEventListener('drop', (event) => {
        event.preventDefault();
        const target = drag && dropTarget(event);
        const moved = drag;
        endDrag();
        if (!target) return;
        if (moved.type) addWidget(moved.type, target.column, target.index);
        else moveWidget(moved.id, target.column, target.index);
    });
    doc.addEventListener('dragend', endDrag);

    decorate();
}

function dropTarget(event) {
    const at = event.target.closest ? event.target : event.target.parentElement;
    let column = at?.closest('[data-pb-kind=column]');

    if (!column) {
        column = at?.closest('[data-pb-kind=section]')?.querySelector('[data-pb-kind=column]');
    }

    if (!column) {
        // Plantilla sin secciones: se creará una al soltar.
        const root = at?.closest('[data-pb-root]');
        return root ? { column: null, index: null, element: root } : null;
    }

    const widgets = [...column.children].filter((c) => c.dataset.pbKind === 'widget');
    let index = widgets.findIndex((w) => {
        const box = w.getBoundingClientRect();
        return event.clientY < box.top + box.height / 2;
    });
    if (index === -1) index = widgets.length;

    return { column: column.dataset.pbNode, index, element: column, widgets };
}

function marker(doc, target) {
    doc.querySelector('.pb-drop')?.remove();
    if (!target) return;

    const line = doc.createElement('div');
    line.className = 'pb-drop';
    const next = target.widgets?.[target.index];
    const previous = target.widgets?.[target.index - 1];
    const box = (next ?? previous ?? target.element).getBoundingClientRect();
    const top = next ? box.top : previous ? box.bottom : box.top;

    line.style.cssText = `top:${top + doc.defaultView.scrollY - 2}px;left:${box.left + doc.defaultView.scrollX}px;width:${box.width}px`;
    doc.body.append(line);
}

function endDrag() {
    drag = null;
    frame.contentDocument?.querySelector('.pb-drop')?.remove();
}

/** Marca la selección, hace arrastrables los bloques y pone la barra de acciones sobre el elemento elegido. */
function decorate() {
    const doc = frame.contentDocument;
    if (!doc?.body) return;

    doc.querySelectorAll('.pb-bar,.pb-drop').forEach((n) => n.remove());
    doc.querySelectorAll('.pb-selected').forEach((n) => n.classList.remove('pb-selected'));
    doc.querySelectorAll('[data-pb-kind=widget]').forEach((n) => n.setAttribute('draggable', 'true'));
    doc.querySelectorAll('[data-pb-node] img,[data-pb-node] a').forEach((n) => n.setAttribute('draggable', 'false'));

    const element = state.selected && doc.querySelector(`[data-pb-node="${state.selected}"]`);
    const found = element && find(state.selected);
    if (!found) return;

    element.classList.add('pb-selected');
    const bar = doc.createElement('div');
    bar.className = 'pb-bar';
    const add = (text, title, action) => {
        const b = doc.createElement('button');
        b.type = 'button';
        b.textContent = text;
        b.title = title;
        b.addEventListener('click', action);
        bar.append(b);
    };
    const label = doc.createElement('span');
    label.textContent = nodeName(found.kind, found.node);
    bar.append(label);
    add('↑', 'Subir', () => shift(found.node.id, -1));
    add('↓', 'Bajar', () => shift(found.node.id, 1));
    add('⧉', 'Duplicar', () => duplicate(found.node.id));
    add('✕', 'Eliminar', () => remove(found.node.id));
    if (found.kind !== 'section') add('⬚', 'Seleccionar la sección', () => select(found.section.id));
    doc.body.append(bar);

    const box = element.getBoundingClientRect();
    const view = doc.defaultView;
    const top = box.top + view.scrollY - bar.offsetHeight - 2;
    bar.style.top = `${Math.max(2, top)}px`;
    bar.style.left = `${Math.max(2, Math.min(box.left + view.scrollX, doc.documentElement.clientWidth - bar.offsetWidth - 2))}px`;
}

/* ---------- guardar, publicar, historial e importar ---------- */

async function save() {
    if (!isDirty()) return true;

    const sent = JSON.stringify(state.design);
    say('Guardando…');

    try {
        const data = await api(urls.save, 'PUT', { payload: base64(sent), lock_version: state.lockVersion });
        state.lockVersion = data.lockVersion;
        state.problems = data.problems;

        // Si no se ha tocado nada mientras se guardaba, se adopta la versión limpia del servidor.
        const untouched = JSON.stringify(state.design) === sent;

        if (untouched) {
            state.design = repair(data.design);
            state.saved = JSON.stringify(state.design);
            if (state.selected && !find(state.selected)) state.selected = null;
        } else {
            state.saved = sent;
        }

        refreshToolbar();
        say(isDirty() ? 'Cambios sin guardar' : 'Borrador guardado');
        renderSide();
        renderCanvas(0);

        return true;
    } catch (error) {
        say(error.message, true);
        return false;
    }
}

function openDialog(...children) {
    dialog.replaceChildren(...children);
    if (!dialog.open) dialog.showModal();
}

const actions = (...buttons) => el('div', { class: 'bx-dialog-actions' }, ...buttons);

async function publish() {
    if (!(await save())) return;

    if (PAGE) {
        openDialog(el('h2', {}, boot.live ? '¿Publicar los cambios de la página?' : '¿Publicar la página?'),
            el('p', {}, `Quedará en la web en ${pageUrl()}.`),
            boot.active ? null : el('p', { class: 'bx-warn' }, 'Este blog todavía no usa el constructor visual: hasta que publiques su diseño no se podrá publicar la página.'),
            actions(button('Cancelar', () => dialog.close()), button('Publicar', confirmPublish, { class: 'bx-primary' })));
        return;
    }

    const first = !boot.active ? ' El blog dejará de usar su plantilla actual y pasará a usar este diseño.' : '';
    openDialog(el('h2', {}, '¿Publicar el diseño?'),
        el('p', {}, `Se regenerarán todas las páginas publicadas del blog con este diseño.${first}`),
        actions(button('Cancelar', () => dialog.close()), button('Publicar y regenerar', confirmPublish, { class: 'bx-primary' })));
}

async function confirmPublish(event) {
    event.target.disabled = true;

    try {
        const { redirect } = await api(urls.publish, 'POST', { lock_version: state.lockVersion });
        state.saved = JSON.stringify(state.design);
        location.href = redirect;
    } catch (error) {
        const problems = error.data?.problems ?? [];
        openDialog(el('h2', {}, error.message),
            el('ul', {}, ...problems.map((p) => el('li', {}, p))),
            actions(button('Cerrar', () => dialog.close())));
    }
}

async function restore(number) {
    try {
        const data = await api(urls.restore, 'POST', { number });
        dialog.close();
        undoStack.push(JSON.stringify(state.design));
        redoStack = [];
        state.design = repair(data.design);
        state.saved = JSON.stringify(state.design);
        state.lockVersion = data.lockVersion;
        state.selected = null;
        refreshToolbar();
        renderSide();
        renderCanvas(0);
        say(`Publicación ${number} recuperada. Publica para aplicarla.`);
    } catch (error) {
        say(error.message, true);
        dialog.close();
    }
}

function showHistory() {
    const rows = boot.versions.map((v) => el('li', {},
        el('span', {}, `Publicación ${v.number} · ${v.date}${v.user ? ' · ' + v.user : ''}`),
        button('Recuperar como borrador', () => restore(v.number))));

    openDialog(el('h2', {}, 'Historial de publicaciones'),
        rows.length ? el('ul', { class: 'bx-versions' }, ...rows) : el('p', {}, PAGE ? 'Todavía no se ha publicado esta página.' : 'Todavía no se ha publicado ningún diseño.'),
        actions(button('Cerrar', () => dialog.close())));
}

function openImport() {
    const area = el('textarea', { placeholder: 'Pega aquí el HTML completo de una página interior de la web (Ctrl+U en el navegador, seleccionar todo y copiar)', spellcheck: 'false' });
    const status = el('p', { class: 'bx-note' }, 'Sustituirá la cabecera, el pie, las hojas de estilo y el código del <head> del diseño. Los colores y tipografías globales se vacían para que manden los de la web. Se puede deshacer.');

    openDialog(el('h2', {}, 'Importar desde una página de la web'), status, area,
        actions(button('Cancelar', () => dialog.close()), button('Importar', async () => {
            try {
                const result = await api(urls.import, 'POST', { payload: base64(area.value) });
                dialog.close();
                applyImport(result);
            } catch (error) {
                status.textContent = error.message;
                status.className = 'bx-warn';
            }
        }, { class: 'bx-primary' })));
}

function applyImport({ stylesheets, favicon, css, headHtml, header, footer }) {
    const wrap = (code) => {
        const section = newSection([undefined]);
        section.style.desktop = {};
        section.settings.full = true;
        const widget = newWidget('html');
        widget.settings.code = code;
        section.columns[0].widgets.push(widget);
        return [section];
    };

    mutate(() => {
        const theme = state.design.theme;
        theme.stylesheets = stylesheets;
        if (favicon) theme.favicon = favicon;
        if (css) theme.css = [theme.css, css].filter(Boolean).join('\n');
        theme.headHtml = headHtml;
        Object.assign(theme, { fontBody: '', fontHeading: '', fontSize: '', colorText: '', colorHeading: '', colorBackground: '', colorAccent: '' });
        Object.assign(theme, { headerOffset: '', headerOffsetMobile: '' });
        if (header) state.design.templates.header.sections = wrap(header);
        if (footer) state.design.templates.footer.sections = wrap(footer);
    });

    // En la siguiente vista previa, con las hojas de la web ya cargadas, se mira si su cabecera es fija.
    detectHeader = !!header;
}

/** Una cabecera fija tapa el principio de la página: se le reserva su alto. */
function reserveFixedHeader() {
    if (!detectHeader) return;
    detectHeader = false;

    const doc = frame.contentDocument;
    const main = doc.querySelector('main');
    if (!main) return;

    let height = 0;

    for (const node of doc.body.querySelectorAll('*')) {
        if (main.contains(node) || !(node.compareDocumentPosition(main) & Node.DOCUMENT_POSITION_FOLLOWING)) continue;
        if (frame.contentWindow.getComputedStyle(node).position !== 'fixed') continue;

        const box = node.getBoundingClientRect();

        // Solo lo que está pegado arriba y tiene alto de cabecera (no avisos ni menús desplegados).
        if (box.top <= 1 && box.height > 20 && box.height < 240 && box.width > doc.documentElement.clientWidth * 0.8) {
            height = Math.max(height, Math.ceil(box.bottom));
        }
    }

    if (height) {
        mutate(() => { state.design.theme.headerOffset = `${height}px`; });
        say(`La cabecera de la web es fija: se le reservan ${height}px (Estilos globales).`);
    }
}

/* ---------- barra superior ---------- */

function renderTabs() {
    $('[data-tabs]').replaceChildren(...Object.entries(TABS).map(([key, label]) => button(label, () => {
        state.tab = key;
        state.selected = null;
        renderTabs();
        renderSide();
        side.scrollTop = 0;
        renderCanvas(0);
    }, { class: key === state.tab ? 'is-on' : '', 'data-tab': key })));

    if (PAGE) return;

    const page = previewPage();
    $('[data-page-wrap]').hidden = state.tab === 'post' || state.tab === 'archive';
    $('[data-article-wrap]').hidden = page !== 'post';
    $('[data-category-wrap]').hidden = page !== 'archive';
}

function setDevice(device) {
    state.device = device;
    canvas.className = `bx-canvas is-${device}`;
    document.querySelectorAll('[data-device]').forEach((b) => b.classList.toggle('is-on', b.dataset.device === device));
    renderSide();
    setTimeout(decorate, 150);
}

function shortcuts(event) {
    const typing = event.target.closest?.('input,textarea,select');
    const key = event.key.toLowerCase();

    if ((event.ctrlKey || event.metaKey) && key === 's') {
        event.preventDefault();
        save();
    } else if (typing || dialog.open) {
        return;
    } else if ((event.ctrlKey || event.metaKey) && (key === 'y' || (key === 'z' && event.shiftKey))) {
        event.preventDefault();
        travel(redoStack, undoStack);
    } else if ((event.ctrlKey || event.metaKey) && key === 'z') {
        event.preventDefault();
        travel(undoStack, redoStack);
    } else if (key === 'delete' && state.selected) {
        remove(state.selected);
    } else if (key === 'escape') {
        select(null);
    }
}

if (!PAGE) {
    $('[data-article]').append(el('option', { value: '' }, boot.articles.length ? 'El último' : 'De ejemplo'), ...boot.articles.map((a) => el('option', { value: a.id }, a.title)));
    $('[data-category]').append(el('option', { value: '' }, 'General'), ...boot.categories.map((c) => el('option', { value: c.slug }, c.name)));
    $('[data-article]').addEventListener('change', (e) => { state.article = e.target.value; renderCanvas(0); });
    $('[data-category]').addEventListener('change', (e) => { state.category = e.target.value; renderCanvas(0); });
    $('[data-page]').addEventListener('change', (e) => { state.page = e.target.value; renderTabs(); renderCanvas(0); });
}
document.querySelectorAll('[data-device]').forEach((b) => b.addEventListener('click', () => setDevice(b.dataset.device)));
$('[data-undo]').addEventListener('click', () => travel(undoStack, redoStack));
$('[data-redo]').addEventListener('click', () => travel(redoStack, undoStack));
$('[data-save]').addEventListener('click', save);
$('[data-publish]').addEventListener('click', publish);
$('[data-history]').addEventListener('click', showHistory);
document.addEventListener('keydown', shortcuts);
window.addEventListener('beforeunload', (event) => { if (isDirty()) event.preventDefault(); });

renderTabs();
setDevice('desktop');
refreshToolbar();
if (boot.dirtyPublished) say('El borrador tiene cambios sin publicar');
loadCanvas();
