/**
 * @package     JoomGallery.Plugin
 * @subpackage  System.JoomMediaFormField
 *
 * @copyright   (C) 2016 - 2026 JoomGallery::ProjectTeam; Tazzios
 * @license     GNU General Public License version 3 or later; see LICENSE
 *
 * Opens the JoomGallery image picker for a media field and writes the
 * path of the chosen image into that field.
 */
import JoomlaDialog from 'joomla.dialog';

const options = Joomla.getOptions('plg_system_joommediaformfield') || {};

// renderMessages shows its text as HTML: escape what comes from the server
const escapeHtml = (s) => String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');

const fetchValue = async (id, type) => {
  // POST: the token stays out of the URL (server logs, Referer)
  const body = new URLSearchParams({ id: String(id), type: type || '', [options.token]: '1' });
  const response = await fetch(options.ajaxUrl, {
    method: 'POST',
    headers: { Accept: 'application/json', 'X-CSRF-Token': options.token },
    body,
    credentials: 'same-origin',
  });
  const json = await response.json();

  if (!json.success || !Array.isArray(json.data) || !json.data[0]) {
    throw new Error(json.message || Joomla.Text._('PLG_SYSTEM_JOOMMEDIAFORMFIELD_ERROR_IMAGE_NOT_FOUND'));
  }

  return json.data[0];
};

const openPicker = (field) => {
  // Image type chosen in the bar of the picker (only with the plugin setting "Let the user choose")
  let type = 'detail';

  const dialog = new JoomlaDialog({
    popupType: 'iframe',
    src: options.modalUrl,
    textHeader: options.modalTitle,
    textClose: Joomla.Text._('JCLOSE'),
    width: '90vw',
    height: '90vh',
  });

  const onSelect = async (event) => {
    const link = event.target.closest('.button-select');

    if (!link) {
      return;
    }

    event.preventDefault();
    event.stopPropagation();

    const id = parseInt(link.getAttribute('data-image-value'), 10);

    if (!id) {
      return;
    }

    try {
      const result = await fetchValue(id, type);

      Joomla.selectedMediaFile = Joomla.selectedMediaFile || {};
      field.setValue(result.value);
      dialog.close();
    } catch (error) {
      Joomla.renderMessages({ error: [escapeHtml(error.message)] });
      dialog.close();
    }
  };

  // The iframe reloads on search, filter and pagination: re-attach every time
  const attach = () => {
    const iframe = dialog.querySelector('iframe');

    if (!iframe) {
      return;
    }

    const bind = () => {
      const doc = iframe.contentDocument;

      if (doc && !doc.joommediaBound) {
        doc.joommediaBound = true;
        doc.addEventListener('click', onSelect, true);
      }

      // Bar at the bottom with the image type, like the editor button
      if (options.chooseType && doc && doc.body && !doc.getElementById('joommedia-bar')) {
        const bar = doc.createElement('div');
        bar.id = 'joommedia-bar';
        bar.className = 'd-flex flex-wrap align-items-end gap-3 px-3 py-2 border-top bg-body shadow';
        bar.style.cssText = 'position:fixed;left:0;right:0;bottom:0;z-index:1000;';
        const wrap = doc.createElement('div');
        wrap.className = 'd-flex flex-column';
        const label = doc.createElement('label');
        label.className = 'form-label small text-muted mb-1';
        label.htmlFor = 'joommedia-type';
        label.textContent = Joomla.Text._('PLG_SYSTEM_JOOMMEDIAFORMFIELD_FIELD_IMAGETYPE_LABEL');
        const sel = doc.createElement('select');
        sel.id = 'joommedia-type';
        sel.className = 'form-select w-auto';
        [['thumbnail', 'THUMBNAIL'], ['detail', 'DETAIL'], ['original', 'ORIGINAL'],
          ...(options.customTypes || []).map((t) => [t, ''])].forEach(([value, key]) => {
          const o = doc.createElement('option');
          o.value = value;
          o.textContent = key ? Joomla.Text._('PLG_SYSTEM_JOOMMEDIAFORMFIELD_IMAGETYPE_' + key) : value;
          o.selected = value === type;
          sel.appendChild(o);
        });
        sel.addEventListener('change', () => { type = sel.value; });
        wrap.append(label, sel);
        bar.appendChild(wrap);
        doc.body.appendChild(bar);
        doc.body.style.paddingBottom = '90px';
      }
    };

    iframe.addEventListener('load', bind);

    if (iframe.contentDocument && iframe.contentDocument.readyState === 'complete'
      && iframe.contentWindow.location.href !== 'about:blank') {
      bind();
    }
  };

  dialog.addEventListener('joomla-dialog:close', () => dialog.destroy());
  dialog.show();
  attach();
};

document.addEventListener('click', (event) => {
  const button = event.target.closest('.joommedia-select');

  if (!button) {
    return;
  }

  const field = button.closest('joomla-field-media');

  if (field && typeof field.setValue === 'function') {
    event.preventDefault();
    openPicker(field);
  }
});
