/**
 * JoomGallery Editor Button Plugin 'JoomGallery'
 * Opens the JoomGallery image selector in a dialog and inserts the chosen images into the editor.
 */
import { JoomlaEditorButton } from 'editor-api';
import JoomlaDialog from 'joomla.dialog';

const options = Joomla.getOptions('plg_editors-xtd_joomgallery') || {};
const text = options.text || {};
// Image types of JoomGallery (administrators can add their own).
const types = options.types && options.types.length ? options.types : ['thumbnail', 'detail', 'original'];
const typeLabel = (t) => text[t] || t;

const esc = (s) => String(s).replace(/&/g, '&amp;').replace(/"/g, '&quot;').replace(/'/g, '&#039;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

// Classes for the 'article image' output, per alignment.
const IMG_CLASS = { left: 'float-start me-3 mb-2', right: 'float-end ms-3 mb-2', center: 'mx-auto d-block' };

/**
 * Builds the code for one image.
 * 'url': plain image with its URL. 'tag': JoomGallery 4 tag, replaced by the image when the page is shown.
 */
// Size value: a number (pixels) or a number with px, %, em, rem, vw or vh. Anything else is ignored.
const SIZE_RE = /^(\d+(?:\.\d+)?)(px|%|em|rem|vw|vh)?$/i;
const cleanSize = (v) => {
  const m = SIZE_RE.exec(String(v || '').trim());

  return m ? `${m[1]}${(m[2] || '').toLowerCase()}` : '';
};

const build = (id, title, type, align, width, height, linked, caption) => {
  if (options.mode === 'url') {
    // Site-relative URL: works in the front-end and, via the base tag, in the back-end editor.
    const src = `index.php?option=com_joomgallery&amp;view=image&amp;format=raw&amp;type=${encodeURIComponent(type)}&amp;id=${encodeURIComponent(id)}`;
    const cls = IMG_CLASS[align] ? ` class="${IMG_CLASS[align]}"` : '';
    const style = [['width', width], ['height', height]].filter(([, v]) => v).map(([k, v]) => `${k}:${/^[\d.]+$/.test(v) ? `${v}px` : v}`);
    let img = `<img src="${src}" alt="joomgallery:${parseInt(id, 10)}"${cls}${style.length ? ` style="${style.join(';')}"` : ''}>`;

    if (linked) {
      img = `<a href="index.php?option=com_joomgallery&amp;view=image&amp;id=${encodeURIComponent(id)}">${img}</a>`;
    }

    return caption ? `<figure>${img}<figcaption>${esc(title)}</figcaption></figure>` : img;
  }

  // The content plugin calls the detail size "image".
  // Only characters that are safe in a tag: a type name with a space or } would break the tag
  const tagType = (type === 'detail' ? 'image' : String(type)).replace(/[^A-Za-z0-9_-]/g, '');
  let tag = `{joomgallery:${parseInt(id, 10)} type=${tagType || 'image'}`;

  if (IMG_CLASS[align]) {
    tag += ` align=${align}${align === 'center' ? '' : ' float=1'}`;
  }

  if (width) {
    tag += ` width=${width}`;
  }

  if (height) {
    tag += ` height=${height}`;
  }

  if (!linked) {
    tag += ' nolink';
  }

  if (caption) {
    tag += ' caption';
  }

  return `${tag}}`;
};

JoomlaEditorButton.registerAction('joomgallery', (editor) => {
  const filterKey = `joomgallery-filter:${window.location.pathname}${window.location.search}`;
  const selected = new Map();
  let type = options.type || 'thumbnail';
  let align = options.align || 'none';
  let width = cleanSize(options.width);
  let height = cleanSize(options.height);
  let linked = options.linked !== false;
  let caption = !!options.caption;

  // Start URL, with the remembered filter when that setting is on.
  let startUrl = options.modal;

  if (options.remember) {
    try {
      const saved = JSON.parse(window.sessionStorage.getItem(filterKey) || '[]');
      (Array.isArray(saved) ? saved : []).forEach(([name, value]) => {
        startUrl += `&${encodeURIComponent(name)}=${encodeURIComponent(value)}`;
      });
    } catch (e) {
      // No remembered filter.
    }
  }

  const dialog = new JoomlaDialog({
    popupType: 'iframe',
    src: startUrl,
    textHeader: options.title,
    popupButtons: [
      ...[['images', startUrl], ['categories', options.categories], ['upload', options.upload], ['category', options.category]]
        .filter(([, url]) => url)
        .map(([key, url]) => ({
          label: text[key],
          // Upload and new category change things, so they get their own colour and a gap.
          className: ['upload', 'category'].includes(key) ? `button btn btn-success${key === 'upload' ? ' ms-3' : ''}` : 'button btn btn-secondary',
          location: 'header',
          onClick: () => {
            dialog.querySelector('iframe').src = url;
          },
        })),
      {
        label: '',
        ariaLabel: 'Close',
        className: 'button-close btn-close',
        data: { buttonClose: '', dialogClose: '' },
        location: 'header',
      },
    ],
  });

  const insertItems = (items) => {
    if (items.length) {
      editor.replaceSelection(items.map(([id, title]) => build(id, title, type, align, width, height, linked, caption)).join(' '));
    }
    dialog.close();
  };

  // Inserts a link around the selected editor text (or the title) to one image or category.
  const insertLink = (id, title, isCategory) => {
    let label = '';

    try {
      label = editor.getSelection() || '';
    } catch (e) {
      label = '';
    }

    const target = `joomgallery:${parseInt(id, 10)}${isCategory ? ' view=category' : ''}`;
    editor.replaceSelection(`<a href="${target}">${label || esc(title)}</a>`);
    dialog.close();
  };

  const linkButton = (doc, id) => {
    const btn = doc.createElement('button');
    btn.type = 'button';
    btn.id = id;
    btn.className = 'btn btn-outline-secondary ms-auto';
    btn.textContent = text.insert_link;
    btn.title = text.insert_link_desc;

    return btn;
  };

  const updateButton = (doc) => {
    const btn = doc.getElementById('joomgallery-insert');

    if (btn) {
      btn.textContent = `${text.insert} (${selected.size})`;
      btn.disabled = selected.size === 0;
    }

    const link = doc.getElementById('joomgallery-link');

    if (link) {
      link.disabled = selected.size !== 1;
    }
  };

  const select = (doc, id, labelText, options2, current, onChange) => {
    const wrap = doc.createElement('div');
    wrap.className = 'd-flex flex-column';
    const label = doc.createElement('label');
    label.className = 'form-label small text-muted mb-1';
    label.textContent = labelText;
    const sel = doc.createElement('select');
    sel.className = 'form-select w-auto';
    sel.id = id;
    label.htmlFor = id;
    options2.forEach(([value, name]) => {
      const o = doc.createElement('option');
      o.value = value;
      o.textContent = name;
      o.selected = value === current;
      sel.appendChild(o);
    });
    sel.addEventListener('change', () => onChange(sel.value));
    wrap.append(label, sel);

    return wrap;
  };

  // Bar at the bottom: size, alignment and the insert button.
  const ensureBar = (doc) => {
    if (doc.getElementById('joomgallery-bar')) {
      updateButton(doc);

      return;
    }

    const bar = doc.createElement('div');
    bar.id = 'joomgallery-bar';
    bar.className = 'd-flex flex-wrap align-items-end gap-3 px-3 py-2 border-top bg-body shadow';
    bar.style.cssText = 'position:fixed;left:0;right:0;bottom:0;z-index:1000;';
    bar.appendChild(select(doc, 'joomgallery-size', text.size, types.map((t) => [t, typeLabel(t)]), type, (v) => { type = v; }));
    [['joomgallery-width', text.width, width, (v) => { width = v; }], ['joomgallery-height', text.height, height, (v) => { height = v; }]].forEach(([id, label, value, set]) => {
      const field = textField(doc, id, label, text.size_hint);
      const input = field.querySelector('input');
      input.value = value || '';
      input.addEventListener('input', () => {
        set(cleanSize(input.value));
        input.classList.toggle('is-invalid', input.value.trim() !== '' && !cleanSize(input.value));
      });
      bar.appendChild(field);
    });
    bar.appendChild(select(doc, 'joomgallery-align', text.align, ['none', 'left', 'right', 'center'].map((a) => [a, text[`align_${a}`]]), align, (v) => { align = v; }));
    [['joomgallery-linked', text.link, linked, (v) => { linked = v; }], ['joomgallery-caption', text.caption, caption, (v) => { caption = v; }]].forEach(([id, label, value, set]) => {
      const field = checkField(doc, id, label);
      const input = field.querySelector('input');
      input.checked = value;
      input.addEventListener('change', () => set(input.checked));
      bar.appendChild(field);
    });
    const btn = doc.createElement('button');
    btn.type = 'button';
    btn.id = 'joomgallery-insert';
    btn.className = 'btn btn-primary';
    btn.addEventListener('click', () => insertItems([...selected.entries()]));
    const linkBtn = linkButton(doc, 'joomgallery-link');
    linkBtn.addEventListener('click', () => {
      const [id, title] = [...selected.entries()][0];
      insertLink(id, title, false);
    });
    bar.append(linkBtn, btn);
    doc.body.appendChild(bar);
    doc.body.style.paddingBottom = '90px';
    updateButton(doc);
  };

  // Remembers the filled in filter fields (empty ones and multi-selects without a choice are skipped).
  const saveFilter = (doc) => {
    const data = [];
    const form = doc.getElementById('adminForm');

    if (!form) {
      return;
    }

    new FormData(form).forEach((value, name) => {
      if (/^(filter|list)\[/.test(name) && !/limitstart|\[select\]/.test(name) && typeof value === 'string' && value !== '') {
        data.push([name, value]);
      }
    });
    window.sessionStorage.setItem(filterKey, JSON.stringify(data));
  };

  // Category list: bar with the tag options, a click on a category inserts {joomgallerycat:ID ...}.
  // First row: which images (sort, top, shuffle). Second row: how they are shown (maximum images, columns).
  let refresh = () => {};
  const selectedCats = new Map();

  // Checkbox that lines up with the fields next to it (label space above, like the other fields).
  const checkField = (doc, id, label) => {
    const wrap = doc.createElement('div');
    wrap.className = 'd-flex flex-column';
    const spacer = doc.createElement('span');
    spacer.className = 'form-label small mb-1';
    spacer.innerHTML = '&nbsp;';
    const check = doc.createElement('div');
    check.className = 'form-check d-flex align-items-center gap-2 mb-0 ps-0';
    check.style.minHeight = '38px';
    const input = doc.createElement('input');
    input.type = 'checkbox';
    input.id = id;
    input.className = 'form-check-input m-0';
    const l = doc.createElement('label');
    l.htmlFor = id;
    l.className = 'form-check-label';
    l.textContent = label;
    check.append(input, l);
    wrap.append(spacer, check);

    return wrap;
  };

  const group = (doc, title) => {
    const row = doc.createElement('div');
    row.className = 'd-flex flex-wrap align-items-end gap-3 mb-2';
    const head = doc.createElement('div');
    head.className = 'w-100 fw-bold small text-uppercase text-muted';
    head.textContent = title;
    row.appendChild(head);

    return row;
  };

  const textField = (doc, id, label, hint) => {
    const wrap = doc.createElement('div');
    wrap.className = 'd-flex flex-column';
    const l = doc.createElement('label');
    l.className = 'form-label small text-muted mb-1';
    l.htmlFor = id;
    l.textContent = label;
    const input = doc.createElement('input');
    input.type = 'text';
    input.id = id;
    input.className = 'form-control w-auto';
    input.style.width = '6em';
    input.placeholder = '300, 50%';
    input.title = hint || '';
    wrap.append(l, input);

    return wrap;
  };

  const numberField = (doc, id, label) => {
    const wrap = doc.createElement('div');
    wrap.className = 'd-flex flex-column';
    const l = doc.createElement('label');
    l.className = 'form-label small text-muted mb-1';
    l.htmlFor = id;
    l.textContent = label;
    const input = doc.createElement('input');
    input.type = 'number';
    input.min = '1';
    input.id = id;
    input.className = 'form-control w-auto';
    input.style.width = '6em';
    wrap.append(l, input);

    return wrap;
  };

  // Inserts {joomgallerycat:3,5 ...}: selection options first, display options last.
  const insertCategories = (ids) => {
    const doc = dialog.querySelector('iframe').contentDocument;
    const val = (id) => parseInt(doc.getElementById(id).value, 10);
    const opts = [];
    const sort = doc.getElementById('joomgallery-sort').value;

    if (doc.getElementById('joomgallery-subcats').checked) {
      opts.push('subcats=1');
    }

    // Sorting, then top (the first X of the sorted list), then shuffle (shuffles that top).
    if (sort) {
      opts.push(`sort=${sort}`);

      if (doc.getElementById('joomgallery-dir').value === 'desc' && sort !== 'random') {
        opts.push('dir=desc');
      }
    }

    if (val('joomgallery-top') > 0) {
      opts.push(`top=${val('joomgallery-top')}`);
    }

    if (doc.getElementById('joomgallery-shuffle').checked) {
      opts.push('shuffle=1');
    }

    if (doc.getElementById('joomgallery-cat-type').value) {
      opts.push(`type=${doc.getElementById('joomgallery-cat-type').value}`);
    }

    if (val('joomgallery-limit') > 0) {
      opts.push(`limit=${val('joomgallery-limit')}`);
    }

    if (val('joomgallery-columns') > 0) {
      opts.push(`columns=${val('joomgallery-columns')}`);
    }

    editor.replaceSelection(`{joomgallerycat:${ids.map((i) => parseInt(i, 10)).join(',')}${opts.length ? ` ${opts.join(' ')}` : ''}}`);
    dialog.close();
  };

  const hookCategories = (doc) => {
    if (!doc.getElementById('joomgallery-cat-bar')) {
      const bar = doc.createElement('div');
      bar.id = 'joomgallery-cat-bar';
      bar.className = 'px-3 pt-2 pb-1 border-top bg-body shadow';
      bar.style.cssText = 'position:fixed;left:0;right:0;bottom:0;z-index:1000;';
      const def = options.catdefaults || {};
      const selection = group(doc, text.group_selection);
      const display = group(doc, text.group_display);

      const sortKeys = ['', 'ordering', 'title', 'date', 'created', 'id', 'hits', 'downloads', 'random'];
      // Subcategories on a line of its own, first.
      const subcats = checkField(doc, 'joomgallery-subcats', text.subcats);
      subcats.classList.add('w-100');
      subcats.firstChild.remove();
      selection.appendChild(subcats);
      selection.append(
        select(doc, 'joomgallery-sort', text.sort, sortKeys.map((k) => [k, k ? text[`sort_${k}`] : text.sort_default]), def.sort || '', () => refresh()),
        select(doc, 'joomgallery-dir', text.dir, [['asc', text.dir_asc], ['desc', text.dir_desc]], def.dir || 'asc', () => {}),
        numberField(doc, 'joomgallery-top', text.top),
        checkField(doc, 'joomgallery-shuffle', text.shuffle)
      );

      display.append(
        select(doc, 'joomgallery-cat-type', text.size, [['', text.type_default], ...types.map((t) => [t, typeLabel(t)])], def.type || '', () => {}),
        numberField(doc, 'joomgallery-limit', text.limit),
        numberField(doc, 'joomgallery-columns', text.columns)
      );
      const catBtn = doc.createElement('button');
      catBtn.type = 'button';
      catBtn.id = 'joomgallery-cat-insert';
      catBtn.className = 'btn btn-primary';
      catBtn.addEventListener('click', () => insertCategories([...selectedCats.keys()]));
      const catLink = linkButton(doc, 'joomgallery-cat-link');
      catLink.addEventListener('click', () => {
        const [id, title] = [...selectedCats.entries()][0];
        insertLink(id, title, true);
      });
      display.append(catLink, catBtn);

      const warn = doc.createElement('div');
      warn.id = 'joomgallery-warn';
      warn.className = 'text-warning small align-self-center';
      display.appendChild(warn);
      bar.append(selection, display);

      // Defaults from the plugin settings.
      const setValue = (id, value) => {
        if (value) {
          selection.querySelector(`#${id}`) ? (selection.querySelector(`#${id}`).value = value) : (display.querySelector(`#${id}`).value = value);
        }
      };
      setValue('joomgallery-top', def.top);
      setValue('joomgallery-limit', def.limit);
      setValue('joomgallery-columns', def.columns);
      subcats.querySelector('input').checked = !!def.subcats;
      selection.querySelector('#joomgallery-shuffle').checked = !!def.shuffle;

      // Switch off options that do nothing for the chosen sorting and warn about limit above top.
      refresh = () => {
        const sortValue = doc.getElementById('joomgallery-sort').value;
        doc.getElementById('joomgallery-dir').disabled = sortValue === '' || sortValue === 'random';
        doc.getElementById('joomgallery-shuffle').disabled = sortValue === 'random';

        if (sortValue === 'random') {
          doc.getElementById('joomgallery-shuffle').checked = false;
        }

        const topValue = parseInt(doc.getElementById('joomgallery-top').value, 10);
        const limitValue = parseInt(doc.getElementById('joomgallery-limit').value, 10);
        warn.textContent = topValue > 0 && limitValue > topValue ? text.warn_limit : '';

        const catBtn = doc.getElementById('joomgallery-cat-insert');
        catBtn.textContent = `${text.insert} (${selectedCats.size})`;
        catBtn.disabled = selectedCats.size === 0;
        doc.getElementById('joomgallery-cat-link').disabled = selectedCats.size !== 1;
      };

      doc.body.appendChild(bar);
      doc.body.style.paddingBottom = '190px';
      ['joomgallery-top', 'joomgallery-limit'].forEach((id) => doc.getElementById(id).addEventListener('input', refresh));
      refresh();
    }

    // Hide the "No category" button, it has no use here.
    doc.querySelectorAll('button.button-select[data-category-value]').forEach((el) => (el.closest('div') ? el.closest('div').remove() : el.remove()));

    doc.querySelectorAll('.button-select[data-category-value]:not([data-joomgallery])').forEach((el) => {
      el.setAttribute('data-joomgallery', '1');
      const id = el.getAttribute('data-category-value');
      const title = el.getAttribute('data-category-title') || '';
      const box = doc.createElement('input');
      box.type = 'checkbox';
      box.className = 'form-check-input me-2';
      box.checked = selectedCats.has(id);
      box.setAttribute('aria-label', title);
      box.addEventListener('change', () => {
        if (box.checked) {
          selectedCats.set(id, title);
        } else {
          selectedCats.delete(id);
        }
        refresh();
      });
      el.parentNode.insertBefore(box, el);

      el.addEventListener('click', (e) => {
        e.preventDefault();

        // With checked categories a click on a title only toggles it, otherwise it inserts that category.
        if (selectedCats.size > 0) {
          box.checked = !box.checked;
          box.dispatchEvent(new Event('change'));

          return;
        }

        insertCategories([id]);
      });
    });

    refresh();
  };

  const hook = () => {
    const frame = dialog.querySelector('iframe');
    const doc = frame && frame.contentDocument;

    if (!doc || !doc.body) {
      return;
    }

    if (doc.querySelector('.button-select[data-category-value]')) {
      hookCategories(doc);

      return;
    }

    // Image list only.
    if (!doc.getElementById('imageList')) {
      return;
    }

    const form = doc.getElementById('adminForm');

    if (form && form.action.indexOf('required=') === -1) {
      form.action += `${form.action.indexOf('?') === -1 ? '?' : '&'}required=1`;
    }

    // Hide the "No image" button, it has no use here.
    doc.querySelectorAll('.button-select[data-image-value="0"]').forEach((el) => (el.closest('div') ? el.closest('div').remove() : el.remove()));

    if (options.remember) {
      saveFilter(doc);
    }

    ensureBar(doc);

    doc.querySelectorAll('.button-select:not([data-joomgallery])').forEach((el) => {
      el.setAttribute('data-joomgallery', '1');
      const id = el.getAttribute('data-image-value');
      const title = el.getAttribute('data-image-title') || '';

      if (!id || id === '0') {
        return;
      }

      const box = doc.createElement('input');
      box.type = 'checkbox';
      box.className = 'form-check-input me-2';
      box.checked = selected.has(id);
      box.setAttribute('aria-label', title);
      box.addEventListener('change', () => {
        if (box.checked) {
          selected.set(id, title);
        } else {
          selected.delete(id);
        }
        updateButton(doc);
      });
      el.parentNode.insertBefore(box, el);

      el.addEventListener('click', (e) => {
        e.preventDefault();

        // With checked images a click on a title only toggles it, otherwise it inserts that image.
        if (selected.size > 0) {
          box.checked = !box.checked;
          box.dispatchEvent(new Event('change'));

          return;
        }

        insertItems([[id, title]]);
      });
    });
  };

  dialog.addEventListener('joomla-dialog:load', () => {
    const frame = dialog.querySelector('iframe');
    hook();

    if (frame && !frame.dataset.joomgallery) {
      frame.dataset.joomgallery = '1';
      frame.addEventListener('load', hook);
    }
  });
  dialog.addEventListener('joomla-dialog:close', () => dialog.destroy());
  dialog.show();
});
