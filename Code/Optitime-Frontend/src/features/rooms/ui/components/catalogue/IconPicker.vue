<template>
  <fieldset class="icons">
    <legend class="ot-field__label">{{ label }}</legend>
    <div class="icons__grid" role="radiogroup" :aria-label="label" @keydown="move">
      <button
        v-for="icon in ICONS"
        :key="icon"
        type="button"
        class="icons__one"
        :class="{ 'is-on': modelValue === icon }"
        role="radio"
        :aria-checked="modelValue === icon ? 'true' : 'false'"
        :aria-label="nameOf(icon)"
        :tabindex="reached === icon ? 0 : -1"
        :title="nameOf(icon)"
        @click="emit('update:modelValue', icon)"
      >
        <i :class="icon" aria-hidden="true"></i>
      </button>
    </div>
  </fieldset>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * The icons a room feature can wear: enough to tell the usual features
 * apart, few enough to choose from at a glance, each named for whoever
 * cannot see it. The arrows move between them the way the page reads.
 * Each is a Bootstrap icon the screens already load, which is what the
 * server accepts.
 */
const ICONS = [
  'bi bi-projector',
  'bi bi-easel3',
  'bi bi-easel2',
  'bi bi-display',
  'bi bi-tv',
  'bi bi-pc-display',
  'bi bi-laptop',
  'bi bi-speaker',
  'bi bi-mic',
  'bi bi-camera-video',
  'bi bi-broadcast',
  'bi bi-snow',
  'bi bi-fan',
  'bi bi-grid-3x2-gap',
  'bi bi-ethernet',
  'bi bi-wifi',
  'bi bi-plug',
  'bi bi-printer',
  'bi bi-headset-vr',
  'bi bi-universal-access',
  'bi bi-droplet',
  'bi bi-lightbulb',
  'bi bi-shield-check',
  'bi bi-stars',
]
/** The arrows that go on, by the way the page reads; the others go back. */
const ON = { ltr: ['ArrowRight', 'ArrowDown'], rtl: ['ArrowLeft', 'ArrowDown'] }
const BACK = { ltr: ['ArrowLeft', 'ArrowUp'], rtl: ['ArrowRight', 'ArrowUp'] }

const props = defineProps({
  modelValue: { type: String, default: '' },
  label: { type: String, required: true },
})
const emit = defineEmits(['update:modelValue'])

const { t } = useI18n()

/** The one the Tab key reaches: the chosen icon, or the first when the list does not hold it. */
const reached = computed(() => (ICONS.includes(props.modelValue) ? props.modelValue : ICONS[0]))
const nameOf = (icon) => t(`pages.roomsManagement.catalogue.icons.${icon.slice(6)}`)

function move(event) {
  const way = getComputedStyle(event.currentTarget).direction === 'rtl' ? 'rtl' : 'ltr'
  const at = ICONS.indexOf(reached.value)
  const steps = {
    Home: -at,
    End: ICONS.length - 1 - at,
    ...Object.fromEntries(ON[way].map((key) => [key, 1])),
    ...Object.fromEntries(BACK[way].map((key) => [key, -1])),
  }
  if (!(event.key in steps)) return
  event.preventDefault()
  const next = (at + steps[event.key] + ICONS.length) % ICONS.length
  emit('update:modelValue', ICONS[next])
  event.currentTarget.children[next]?.focus()
}
</script>

<style scoped>
.icons {
  min-inline-size: 0;
  margin: 0;
  padding: 0;
  border: 0;
}

.icons__grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(var(--ot-control), 1fr));
  gap: var(--ot-s-2);
}

.icons__one {
  display: grid;
  place-items: center;
  block-size: var(--ot-control);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface);
  font-size: var(--ot-t-md);
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-out);
}

.icons__one.is-on {
  border-color: var(--ot-brand-500);
  background: color-mix(in srgb, var(--ot-brand-500) 12%, var(--ot-surface));
  color: var(--ot-brand-600);
}

.icons__one:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.icons__one:active {
  transform: scale(0.94);
}

@media (hover: hover) and (pointer: fine) {
  .icons__one:hover {
    border-color: var(--ot-border-strong);
    color: var(--ot-text);
  }
}

@media (prefers-reduced-motion: reduce) {
  .icons__one {
    transition: none;
  }
}
</style>
