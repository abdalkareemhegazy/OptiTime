<template>
  <Teleport to="body">
    <transition name="modal" @after-enter="focusFirst" @after-leave="restoreFocus">
      <div
        v-if="open"
        class="ask"
        role="alertdialog"
        aria-modal="true"
        :aria-labelledby="titleId"
        @keydown.esc.stop="cancel"
        @keydown.tab="trapTab"
      >
        <div class="ask__scrim" aria-hidden="true" @click="cancel"></div>

        <div ref="cardEl" class="ask__card" :class="{ 'is-calm': blocked || calm }" tabindex="-1">
          <header class="ask__head">
            <span class="ask__mark" aria-hidden="true"><i :class="icon"></i></span>
            <div class="ask__titles">
              <h2 :id="titleId" class="ask__title">{{ title }}</h2>
              <p v-if="name" class="ask__thing">
                <slot name="emblem">
                  <i v-if="thingIcon" :class="thingIcon" aria-hidden="true"></i>
                </slot>
                <span class="ask__name">{{ name }}</span>
                <span v-if="code" class="ot-badge is-plain" dir="ltr">{{ code }}</span>
              </p>
            </div>
          </header>

          <p class="ask__text">{{ text }}</p>

          <dl v-if="facts.length" class="ot-facts">
            <div
              v-for="(fact, index) in facts"
              :key="fact.label"
              class="ot-facts__item"
              :style="{ '--i': index }"
            >
              <dt><i :class="fact.icon" aria-hidden="true"></i> {{ fact.label }}</dt>
              <dd>{{ fact.value }}</dd>
            </div>
          </dl>

          <slot />

          <p v-if="note" class="ot-note">
            <i class="bi bi-info-circle" aria-hidden="true"></i>{{ note }}
          </p>
          <p v-if="advice" class="ot-note is-seal">
            <i class="bi bi-lightbulb" aria-hidden="true"></i>{{ advice }}
          </p>
          <p v-if="error" class="ot-note is-danger" role="alert">
            <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>{{ error }}
          </p>

          <div class="ask__actions">
            <AppButton class="ask__cancel" :disabled="busy" variant="quiet" @click="cancel">
              {{ cancelLabel }}
            </AppButton>
            <slot name="instead" />
            <AppButton
              v-if="!blocked"
              :disabled="confirmDisabled"
              :icon="confirmIcon"
              :loading="busy"
              :variant="calm ? 'primary' : 'destroy'"
              @click="$emit('confirm')"
            >
              {{ confirmLabel }}
            </AppButton>
          </div>
        </div>
      </div>
    </transition>
  </Teleport>
</template>

<script setup>
/**
 * Asking before something is done that is not easily undone: what it is about,
 * what stands on it, and, when it cannot be done, why and what to do instead.
 * Each screen says it in its own words; `blocked` leaves only the way back (and
 * what is offered `instead`).
 */
import { nextTick, ref, watch } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import { usePanelFocus } from '@/lib/usePanelFocus'

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, default: '' },
  text: { type: String, default: '' },
  icon: { type: String, default: 'bi bi-trash3-fill' },
  /** The thing itself: its name, its code, and an icon unless the `emblem` slot draws one. */
  name: { type: String, default: '' },
  code: { type: String, default: '' },
  thingIcon: { type: String, default: '' },
  /** What stands on it: `{ icon, label, value }` each. */
  facts: { type: Array, default: () => [] },
  note: { type: String, default: '' },
  advice: { type: String, default: '' },
  blocked: { type: Boolean, default: false },
  /** Nothing is lost by it: in the interface's own colour, not the red of a deletion. */
  calm: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
  cancelLabel: { type: String, required: true },
  confirmLabel: { type: String, default: '' },
  confirmIcon: { type: String, default: 'bi bi-trash3' },
  confirmDisabled: { type: Boolean, default: false },
})

const emit = defineEmits(['confirm', 'cancel'])

const titleId = `ask-${Math.random().toString(36).slice(2, 8)}`
const cardEl = ref(null)
// The safe choice first.
const { focusFirst, restoreFocus, trapTab } = usePanelFocus(cardEl, () => props.open, {
  first: '.ask__cancel',
})

function cancel() {
  if (!props.busy) emit('cancel')
}

// A refusal leaves the press that asked it disabled a moment: the eye and the
// keys come back to the sheet, so Escape and Tab still work in it.
watch(
  () => props.error,
  (error) => error && props.open && nextTick(() => cardEl.value?.focus()),
)
</script>

<style scoped>
/* It rises from the bottom edge as a sheet, its presses near the hand on any screen. */
.ask {
  position: fixed;
  inset: 0;
  z-index: 1300;
  display: grid;
  place-items: end center;
  padding: var(--ot-s-5) var(--ot-s-5) 0;
}

.ask__scrim {
  position: absolute;
  inset: 0;
  background: var(--ot-scrim);
}

/* A slip of the page's paper, ruled along its top in the colour of what it asks. */
.ask__card {
  --tone: var(--ot-danger);

  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4);
  inline-size: min(520px, 100%);
  max-block-size: calc(100% - var(--ot-s-10));
  padding: var(--ot-s-6) var(--ot-s-6) max(var(--ot-s-6), env(safe-area-inset-bottom));
  overflow-y: auto;
  overscroll-behavior: contain;
  border-block-start: var(--ot-rule) solid var(--tone);
  border-radius: var(--ot-r-xl) var(--ot-r-xl) 0 0;
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
}

.ask__card.is-calm {
  --tone: var(--ot-brand-600);
}

.ask__card:focus {
  outline: none;
}

.ask__head {
  display: flex;
  align-items: flex-start;
  gap: var(--ot-s-3);
}

.ask__mark {
  display: grid;
  flex: none;
  place-items: center;
  inline-size: var(--ot-control-lg);
  block-size: var(--ot-control-lg);
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--tone) 10%, var(--ot-surface));
  font-size: var(--ot-t-lg);
  color: var(--tone);
  animation: ot-pop var(--ot-d-stage) var(--ot-ease-spring) both;
}

.ask__titles {
  display: grid;
  gap: var(--ot-s-1);
  min-inline-size: 0;
}

.ask__title {
  margin: 0;
  font-family: var(--ot-font-display);
  font-size: var(--ot-t-md);
  font-weight: 700;
  line-height: var(--ot-lh-snug);
  overflow-wrap: anywhere;
}

/* The thing's sign, its name and its code on one line; a long name wraps beside its sign. */
.ask__thing {
  display: flex;
  align-items: center;
  gap: var(--ot-s-2);
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
  overflow-wrap: anywhere;
}

.ask__name {
  min-inline-size: 0;
}

.ask__text {
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.ask__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: var(--ot-s-2);
}

.modal-enter-active,
.modal-leave-active {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.modal-enter-active .ask__card,
.modal-leave-active .ask__card {
  transition: transform var(--ot-d-slow) var(--ot-ease-drawer);
}

.modal-enter-from,
.modal-leave-to {
  opacity: 0;
}

.modal-enter-from .ask__card,
.modal-leave-to .ask__card {
  transform: translateY(100%);
}

/* On a phone it takes the whole width, its presses side by side under the thumb. */
@media (max-width: 640px) {
  .ask {
    place-items: end stretch;
    padding: 0;
  }

  .ask__card {
    inline-size: 100%;
    padding: var(--ot-s-5) var(--ot-s-4) max(var(--ot-s-4), env(safe-area-inset-bottom));
  }

  .ask__actions > * {
    flex: 1 1 auto;
  }
}

@media (prefers-reduced-motion: reduce) {
  .ask__mark {
    animation: none;
  }

  .modal-enter-from .ask__card,
  .modal-leave-to .ask__card {
    transform: none;
  }
}
</style>
