/**
 * Direktif Global Vue `v-tooltip` untuk menampilkan UI Tooltip Responsif & menghapus tooltip native browser.
 *
 * Pemakaian:
 * - v-tooltip="'Edit Biodata Peserta'"
 * - v-tooltip="{ text: 'Unduh Foto Original', placement: 'bottom' }"
 */
function applyTooltipAttrs(el, binding) {
  if (!el) return;

  // Pastikan tooltip native bawaan browser tidak muncul
  if (el.hasAttribute('title')) {
    el.removeAttribute('title');
  }

  let text = '';
  let placement = 'top';

  if (typeof binding.value === 'string') {
    text = binding.value;
  } else if (binding.value && typeof binding.value === 'object') {
    text = binding.value.text || '';
    placement = binding.value.placement || 'top';
  }

  if (text && String(text).trim() !== '') {
    el.setAttribute('data-ui-tooltip', String(text).trim());
    el.setAttribute('data-ui-tooltip-placement', placement);
  } else {
    el.removeAttribute('data-ui-tooltip');
    el.removeAttribute('data-ui-tooltip-placement');
  }
}

export default {
  mounted(el, binding) {
    applyTooltipAttrs(el, binding);
  },
  updated(el, binding) {
    applyTooltipAttrs(el, binding);
  },
  unmounted(el) {
    if (!el) return;
    el.removeAttribute('data-ui-tooltip');
    el.removeAttribute('data-ui-tooltip-placement');
  },
};
