<template>
  <Teleport to="body">
    <transition name="drawer" @after-enter="focusFirst" @after-leave="restoreFocus">
      <div v-if="open" class="re" @keydown.esc.stop="$emit('close')" @keydown.tab="trapTab">
        <div class="re__scrim" aria-hidden="true" @click="$emit('close')"></div>

        <aside
          ref="panelEl"
          class="re__panel"
          :class="[`is-${tone}`, { 'is-wide': wide }]"
          role="dialog"
          aria-modal="true"
          :aria-labelledby="titleId"
          tabindex="-1"
        >
          <header class="re__head">
            <div class="re__head-row">
              <span class="re__badge" aria-hidden="true"><i :class="icon"></i></span>
              <div class="re__titles">
                <p v-if="eyebrow" class="re__eyebrow">{{ eyebrow }}</p>
                <h2 :id="titleId" class="re__title">{{ title }}</h2>
                <div v-if="$slots.chips" class="re__chips"><slot name="chips" /></div>
              </div>
              <button
                type="button"
                class="re__close"
                :aria-label="closeLabel"
                @click="$emit('close')"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>
            <div v-if="$slots.tools" class="re__tools"><slot name="tools" /></div>
          </header>

          <div class="re__body"><slot /></div>
          <footer v-if="$slots.foot" class="re__foot"><slot name="foot" /></footer>
        </aside>
      </div>
    </transition>
  </Teleport>
</template>

<script setup>
/**
 * A side panel over the page: a room's days and an hour of the week on the
 * occupancy screen, a teacher's profile on the instructors screen, a course
 * on the courses register. A sheet of the page's paper with its margin rule,
 * the colour of the area it belongs to along its top, an icon, an eyebrow,
 * the title and chips, a slot for tools under the title (a week's
 * navigation, a panel's tabs), a body that scrolls, and a foot that stays put
 * for the panel's own actions. On a phone it rises from the bottom. Focus
 * stays inside while it is open and goes back where it came from, even when
 * one panel opens another.
 */
import { ref } from 'vue'
import { usePanelFocus } from '@/lib/usePanelFocus'

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, default: '' },
  eyebrow: { type: String, default: '' },
  icon: { type: String, default: 'bi bi-door-open' },
  closeLabel: { type: String, default: '' },
  /** The colour of the area it belongs to: brand, emerald, violet, cyan, amber, info, warning. */
  tone: { type: String, default: 'brand' },
  /** Room for a table: a course's sections, a week. */
  wide: { type: Boolean, default: false },
  /** What takes the focus as it opens, as a selector; the panel itself when nothing is said. */
  first: { type: String, default: '' },
})

defineEmits(['close'])

const titleId = `oc-${Math.random().toString(36).slice(2, 8)}-title`
const panelEl = ref(null)
const { focusFirst, restoreFocus, trapTab } = usePanelFocus(panelEl, () => props.open, {
  first: () => props.first,
})
</script>

<style scoped>
.re {
  position: fixed;
  inset: 0;
  z-index: 1200;
  display: flex;
  justify-content: flex-end;
}

.re__scrim {
  position: absolute;
  inset: 0;
  background: var(--ot-scrim);
}

.re__panel {
  --tone: var(--ot-brand-600);

  position: relative;
  display: flex;
  flex-direction: column;
  inline-size: min(620px, 100%);
  block-size: 100%;
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
  outline: none;
}

.re__panel.is-wide {
  inline-size: min(820px, 100%);
}

.re__panel.is-emerald {
  --tone: var(--ot-emerald);
}

.re__panel.is-violet {
  --tone: var(--ot-violet);
}

.re__panel.is-cyan {
  --tone: var(--ot-cyan);
}

.re__panel.is-amber,
.re__panel.is-warning {
  --tone: var(--ot-warning);
}

.re__panel.is-info {
  --tone: var(--ot-info);
}

/* ---- The head: the page's paper, its margin rule, the area's colour along the top ---- */

.re__head {
  position: relative;
  flex: none;
  padding: var(--ot-s-5) var(--ot-s-6) var(--ot-s-4);
  padding-inline-start: calc(var(--ot-s-6) + var(--ot-s-4));
  border-block-start: var(--ot-rule) solid var(--tone);
  border-block-end: 1px solid var(--ot-border-soft);
  background: var(--ot-surface);
}

.re__head::before {
  content: '';
  position: absolute;
  inset-block: 0;
  inset-inline-start: var(--ot-s-4);
  inline-size: var(--ot-s-1);
  border-inline: 1px solid var(--ot-seal);
  opacity: 0.45;
  transform-origin: top;
  animation: ot-margin var(--ot-d-scene) var(--ot-ease-out) var(--ot-d-fast) both;
}

.re__head-row {
  display: flex;
  align-items: flex-start;
  gap: var(--ot-s-3);
}

.re__badge {
  display: grid;
  flex: none;
  place-items: center;
  inline-size: var(--ot-control-lg);
  block-size: var(--ot-control-lg);
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--tone) 10%, var(--ot-surface));
  font-size: var(--ot-t-lg);
  color: var(--tone);
}

.re__titles {
  flex: 1;
  min-inline-size: 0;
}

.re__eyebrow {
  margin: 0 0 var(--ot-s-half);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--tone);
}

.re__title {
  margin: 0 0 var(--ot-s-2);
  font-family: var(--ot-font-display);
  font-size: var(--ot-t-lg);
  font-weight: 700;
  line-height: var(--ot-lh-snug);
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.re__chips {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-1) var(--ot-s-2);
}

.re__chips :deep(.re__chip) {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-1);
  max-inline-size: 100%;
  min-block-size: var(--ot-s-6);
  padding: 0 var(--ot-s-2);
  overflow: hidden;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.re__close {
  display: grid;
  flex: none;
  place-items: center;
  inline-size: var(--ot-control-sm);
  block-size: var(--ot-control-sm);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    background-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.re__close:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.re__tools {
  margin-block-start: var(--ot-s-3);
}

.re__body {
  flex: 1;
  min-block-size: 0;
  padding: var(--ot-s-5) var(--ot-s-6) var(--ot-s-6);
  overflow-y: auto;
  overscroll-behavior: contain;
}

.re__foot {
  flex: none;
  padding: var(--ot-s-3) var(--ot-s-6);
  border-block-start: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
}

@media (hover: hover) and (pointer: fine) {
  .re__close:hover {
    background: var(--ot-surface-2);
    color: var(--ot-text);
    transform: rotate(90deg);
  }
}

/* ---- Coming and going: from the page's end, or from below on a phone ---- */

.drawer-enter-active .re__panel,
.drawer-leave-active .re__panel {
  transition: transform var(--ot-d-slow) var(--ot-ease-drawer);
}

.drawer-enter-active .re__scrim,
.drawer-leave-active .re__scrim {
  transition: opacity var(--ot-d-slow) var(--ot-ease);
}

.drawer-enter-from .re__panel,
.drawer-leave-to .re__panel {
  transform: translateX(100%);
}

html[dir='rtl'] .drawer-enter-from .re__panel,
html[dir='rtl'] .drawer-leave-to .re__panel {
  transform: translateX(-100%);
}

.drawer-enter-from .re__scrim,
.drawer-leave-to .re__scrim {
  opacity: 0;
}

@media (max-width: 640px) {
  .re {
    align-items: flex-end;
  }

  .re__panel,
  .re__panel.is-wide {
    inline-size: 100%;
    block-size: calc(100% - var(--ot-s-6));
    border-start-start-radius: var(--ot-r-xl);
    border-start-end-radius: var(--ot-r-xl);
  }

  /* The head has the corners itself: clipped by the panel, they could turn black while it scrolls. */
  .re__head {
    border-start-start-radius: inherit;
    border-start-end-radius: inherit;
    padding: var(--ot-s-4);
    padding-inline-start: calc(var(--ot-s-4) + var(--ot-s-3));
  }

  .re__head::before {
    inset-inline-start: var(--ot-s-3);
  }

  .re__body {
    padding: var(--ot-s-4);
  }

  .re__foot {
    padding: var(--ot-s-3) var(--ot-s-4);
    padding-block-end: max(var(--ot-s-3), env(safe-area-inset-bottom));
  }

  .drawer-enter-from .re__panel,
  .drawer-leave-to .re__panel,
  html[dir='rtl'] .drawer-enter-from .re__panel,
  html[dir='rtl'] .drawer-leave-to .re__panel {
    transform: translateY(100%);
  }
}

@media (prefers-reduced-motion: reduce) {
  .re__head::before {
    animation: none;
  }

  .drawer-enter-active .re__panel,
  .drawer-leave-active .re__panel {
    transition: none;
  }
}
</style>
