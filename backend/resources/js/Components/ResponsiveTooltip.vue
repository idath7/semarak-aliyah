<script setup>
import { ref, onMounted, onUnmounted, nextTick } from 'vue';
import { router } from '@inertiajs/vue3';

const visible = ref(false);
const text = ref('');
const placement = ref('top'); // 'top' | 'bottom'
const tooltipX = ref(0);
const tooltipY = ref(0);
const arrowOffset = ref(0);
const tooltipRef = ref(null);

let activeTarget = null;
let showTimer = null;
let hideTimer = null;
let removeInertiaListener = null;

function resolveTarget(el) {
  if (!el || !(el instanceof Element)) return null;
  const matched = el.closest('[data-ui-tooltip], [title]');
  if (!matched) return null;

  // Abaikan <svg><title>...</title></svg> atau elemen non-interaktif yang bukan target tooltip
  if (matched.tagName === 'svg' || matched.tagName === 'TITLE') return null;

  // Auto-upgrade native browser `title` attribute pada elemen interaktif / aksi
  if (matched.hasAttribute('title')) {
    const rawTitle = matched.getAttribute('title');
    if (rawTitle && rawTitle.trim() !== '') {
      matched.setAttribute('data-ui-tooltip', rawTitle.trim());
    }
    matched.removeAttribute('title');
  }

  const tip = matched.getAttribute('data-ui-tooltip');
  if (!tip || tip.trim() === '') return null;

  return matched;
}

async function computePosition(target) {
  if (!target || !document.body.contains(target)) {
    visible.value = false;
    return;
  }

  const preferred = target.getAttribute('data-ui-tooltip-placement') || 'top';
  const rect = target.getBoundingClientRect();

  // Pastikan DOM tooltip sudah ter-render sebelum diukur
  await nextTick();
  const tipEl = tooltipRef.value;
  if (!tipEl) return;

  const tipRect = tipEl.getBoundingClientRect();
  const vw = window.innerWidth;
  const vh = window.innerHeight;
  const gap = 8;
  const padding = 10;

  let finalPlacement = preferred;
  if (preferred === 'top' && rect.top - tipRect.height - gap < 56) {
    finalPlacement = 'bottom';
  } else if (preferred === 'bottom' && rect.bottom + tipRect.height + gap > vh - padding) {
    finalPlacement = 'top';
  }

  const targetCenterX = rect.left + rect.width / 2;
  let left = targetCenterX - tipRect.width / 2;

  // Auto-clamp horizontal agar tidak terpotong tepi layar mobile maupun desktop
  if (left < padding) {
    left = padding;
  } else if (left + tipRect.width > vw - padding) {
    left = vw - padding - tipRect.width;
  }

  let top = finalPlacement === 'top'
    ? rect.top - tipRect.height - gap
    : rect.bottom + gap;

  // Clamp vertical fallback
  if (top < padding) top = rect.bottom + gap;
  if (top + tipRect.height > vh - padding) {
    top = Math.max(padding, rect.top - tipRect.height - gap);
  }

  // Hitung posisi panah agar tetap menunjuk titik tengah tombol target
  const rawArrowLeft = targetCenterX - left;
  const clampedArrow = Math.max(12, Math.min(tipRect.width - 12, rawArrowLeft));

  placement.value = finalPlacement;
  tooltipX.value = Math.round(left);
  tooltipY.value = Math.round(top);
  arrowOffset.value = Math.round(clampedArrow);
}

function showFor(target, delay = 90) {
  clearTimeout(hideTimer);
  clearTimeout(showTimer);

  const tip = target?.getAttribute('data-ui-tooltip');
  if (!tip) return;

  activeTarget = target;
  showTimer = setTimeout(async () => {
    if (!activeTarget || !document.body.contains(activeTarget)) return;
    text.value = tip;
    visible.value = true;
    await computePosition(activeTarget);
  }, delay);
}

function hideImmediately() {
  clearTimeout(showTimer);
  clearTimeout(hideTimer);
  visible.value = false;
  activeTarget = null;
}

function handlePointerOver(e) {
  // Jangan tampilkan tooltip sticky pada perangkat layar sentuh saat tap
  if (e.pointerType === 'touch') return;
  const target = resolveTarget(e.target);
  if (!target) {
    if (activeTarget && (!e.relatedTarget || !activeTarget.contains(e.relatedTarget))) {
      hideImmediately();
    }
    return;
  }
  if (target === activeTarget && visible.value) return;
  showFor(target, 80);
}

function handlePointerOut(e) {
  if (!activeTarget) return;
  const related = e.relatedTarget;
  if (related && activeTarget.contains(related)) return;
  const nextTarget = resolveTarget(related);
  if (nextTarget && nextTarget === activeTarget) return;

  clearTimeout(showTimer);
  hideTimer = setTimeout(() => {
    visible.value = false;
    activeTarget = null;
  }, 60);
}

function handleFocusIn(e) {
  const target = resolveTarget(e.target);
  if (!target) return;
  // Tampilkan tooltip responsif pada navigasi keyboard (:focus-visible)
  if (target.matches(':focus-visible')) {
    showFor(target, 40);
  }
}

function handleFocusOut() {
  hideImmediately();
}

function handleKeyDown(e) {
  if (e.key === 'Escape') {
    hideImmediately();
  }
}

onMounted(() => {
  document.addEventListener('pointerover', handlePointerOver, { passive: true });
  document.addEventListener('pointerout', handlePointerOut, { passive: true });
  document.addEventListener('pointerdown', hideImmediately, { passive: true });
  document.addEventListener('focusin', handleFocusIn, { passive: true });
  document.addEventListener('focusout', handleFocusOut, { passive: true });
  document.addEventListener('scroll', hideImmediately, { capture: true, passive: true });
  document.addEventListener('keydown', handleKeyDown, { passive: true });
  window.addEventListener('resize', hideImmediately, { passive: true });

  removeInertiaListener = router.on('start', hideImmediately);
});

onUnmounted(() => {
  hideImmediately();
  document.removeEventListener('pointerover', handlePointerOver);
  document.removeEventListener('pointerout', handlePointerOut);
  document.removeEventListener('pointerdown', hideImmediately);
  document.removeEventListener('focusin', handleFocusIn);
  document.removeEventListener('focusout', handleFocusOut);
  document.removeEventListener('scroll', hideImmediately, { capture: true });
  document.removeEventListener('keydown', handleKeyDown);
  window.removeEventListener('resize', hideImmediately);
  if (typeof removeInertiaListener === 'function') {
    removeInertiaListener();
  }
});
</script>

<template>
  <Teleport to="body">
    <div
      v-if="visible && text"
      ref="tooltipRef"
      role="tooltip"
      class="semarak-ui-tooltip"
      :class="`placement-${placement}`"
      :style="{
        left: `${tooltipX}px`,
        top: `${tooltipY}px`,
        '--tooltip-arrow-x': `${arrowOffset}px`
      }"
    >
      <span class="semarak-ui-tooltip-text">{{ text }}</span>
      <span class="semarak-ui-tooltip-arrow"></span>
    </div>
  </Teleport>
</template>

<style>
.semarak-ui-tooltip {
  position: fixed;
  z-index: 99999;
  pointer-events: none;
  max-width: min(270px, calc(100vw - 20px));
  padding: 6px 11px;
  border-radius: 8px;
  font-family: 'Poppins', -apple-system, BlinkMacSystemFont, sans-serif;
  font-size: 11.5px;
  font-weight: 500;
  line-height: 1.4;
  text-align: center;
  word-break: break-word;
  /* Light Mode: Teks putih di atas latar gelap pekat (kontras > 14:1) */
  background-color: #0f172a;
  color: #ffffff;
  border: 1px solid rgba(255, 255, 255, 0.14);
  box-shadow: 0 10px 25px -5px rgba(15, 23, 42, 0.35), 0 4px 10px -2px rgba(15, 23, 42, 0.2);
  animation: semarakTooltipFade 0.12s cubic-bezier(0.16, 1, 0.3, 1) forwards;
}

.semarak-ui-tooltip-arrow {
  position: absolute;
  left: var(--tooltip-arrow-x, 50%);
  width: 8px;
  height: 8px;
  background-color: #0f172a;
  transform: translateX(-50%) rotate(45deg);
}

.semarak-ui-tooltip.placement-top .semarak-ui-tooltip-arrow {
  bottom: -4.5px;
  border-right: 1px solid rgba(255, 255, 255, 0.14);
  border-bottom: 1px solid rgba(255, 255, 255, 0.14);
}

.semarak-ui-tooltip.placement-bottom .semarak-ui-tooltip-arrow {
  top: -4.5px;
  border-left: 1px solid rgba(255, 255, 255, 0.14);
  border-top: 1px solid rgba(255, 255, 255, 0.14);
}

/* Dark Mode: Teks gelap pekat di atas latar terang kontras tinggi WCAG AAA */
[data-bs-theme="dark"] .semarak-ui-tooltip,
[data-layout-mode="dark"] .semarak-ui-tooltip {
  background-color: #f8fafc;
  color: #0f172a;
  border-color: #cbd5e1;
  box-shadow: 0 12px 28px -4px rgba(0, 0, 0, 0.55), 0 4px 12px -2px rgba(0, 0, 0, 0.35);
}

[data-bs-theme="dark"] .semarak-ui-tooltip-arrow,
[data-layout-mode="dark"] .semarak-ui-tooltip-arrow {
  background-color: #f8fafc;
  border-color: #cbd5e1 !important;
}

@keyframes semarakTooltipFade {
  from {
    opacity: 0;
    transform: translateY(2px) scale(0.98);
  }
  to {
    opacity: 1;
    transform: translateY(0) scale(1);
  }
}
</style>
