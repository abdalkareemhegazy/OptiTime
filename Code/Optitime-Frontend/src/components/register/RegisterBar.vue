<template>
  <div class="bar">
    <div class="bar__line">
      <label class="ot-search bar__search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input
          ref="search"
          v-model="q"
          class="ot-input"
          type="search"
          spellcheck="false"
          enterkeyhint="search"
          :placeholder="placeholder"
          :aria-label="placeholder"
          aria-keyshortcuts="/"
          @keydown.enter="emit('enter')"
          @keydown.esc="q = ''"
        />
        <kbd v-if="!q" class="bar__key" :title="t(`${KEY}.searchKey`)">/</kbd>
      </label>

      <slot name="place" />

      <label v-if="sorts.length > 1" class="bar__sort">
        <i class="bi bi-sort-down" aria-hidden="true"></i>
        <select v-model="sort" class="ot-input" :aria-label="t(`${KEY}.sort`)">
          <option v-for="order in sorts" :key="order.value" :value="order.value">
            {{ order.label }}
          </option>
        </select>
      </label>

      <button
        v-if="facets.length"
        type="button"
        class="ot-btn bar__filter"
        :class="{ 'is-on': open }"
        :aria-expanded="open ? 'true' : 'false'"
        :aria-controls="facetsId"
        @click="open = !open"
      >
        <i class="bi bi-sliders2" aria-hidden="true"></i>
        <span class="ot-btn__label">{{ t(`${KEY}.filters`) }}</span>
        <span v-if="chosenCount" :key="chosenCount" class="bar__badge">{{ chosenCount }}</span>
      </button>

      <slot />
      <p class="bar__shown" aria-live="polite">{{ shown }}</p>
    </div>

    <RegisterFacets
      v-if="open && facets.length"
      :id="facetsId"
      v-model:sort="sort"
      :close="close"
      :facets="facets"
      :sorts="sorts"
      @pick="(key, value) => emit('pick', key, value)"
    />
    <NarrowingChips
      v-if="chips.length"
      :chips="chips"
      @clear="emit('clear')"
      @remove="emit('remove', $event)"
    />
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref, useId } from 'vue'
import { useI18n } from 'vue-i18n'
import NarrowingChips from '@/components/register/NarrowingChips.vue'
import RegisterFacets from '@/components/register/RegisterFacets.vue'

/**
 * A register's bar: the search ("/" anywhere on the page goes to it), the
 * order, the filters under their button, how many rows are shown, and all the
 * register is narrowed by, each with a press to take it away. Its slot is for
 * what only one page has; `place`, for a choice as broad as the search itself.
 */
const KEY = 'common.register'
const TYPING = 'input, textarea, select, [contenteditable="true"]'

const props = defineProps({
  placeholder: { type: String, required: true },
  /** How many are shown, in words. */
  shown: { type: String, default: '' },
  /** @type {Array<{ value: string, label: string }>} */
  sorts: { type: Array, default: () => [] },
  /** @type {Array<{ key: string, label: string, chosen: string, choices: Array<{ value: string, label: string, count: number }> }>} */
  facets: { type: Array, default: () => [] },
  /** @type {Array<{ key: string, text: string }>} */
  chips: { type: Array, default: () => [] },
  /** In a list beside something else: its filters take a line each. */
  close: { type: Boolean, default: false },
})
const emit = defineEmits(['pick', 'remove', 'clear', 'enter'])
const q = defineModel('q', { type: String, required: true })
const sort = defineModel('sort', { type: String, default: '' })

const { t } = useI18n()
const facetsId = useId()
const open = ref(false)
const chosenCount = computed(() => props.facets.filter((facet) => facet.chosen).length)

const search = ref(null)

/** Ready to be written in, over what it says. */
function begin() {
  search.value?.focus()
  search.value?.select()
}
defineExpose({ begin })

function onKey(event) {
  if (event.key !== '/' || event.ctrlKey || event.metaKey || event.altKey) return
  if (event.target.closest?.(TYPING)) return
  // Under a panel, it is not the one meant.
  const over = document.querySelector('[aria-modal="true"]')
  if (over && !over.contains(search.value)) return
  event.preventDefault()
  begin()
}

onMounted(() => window.addEventListener('keydown', onKey))
onBeforeUnmount(() => window.removeEventListener('keydown', onKey))
</script>

<style scoped>
.bar {
  display: grid;
  border-block-end: 1px solid var(--ot-border-soft);
}

.bar__line {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-2) var(--ot-s-3);
  padding: var(--ot-s-3) var(--ot-s-5);
}

/* ---- The search ---- */

.bar__search {
  flex: 1 1 280px;
  min-inline-size: 0;
}

.bar__search .ot-input {
  inline-size: 100%;
}

.bar__key {
  position: absolute;
  inset-inline-end: var(--ot-s-2);
  display: grid;
  place-items: center;
  inline-size: var(--ot-s-6);
  block-size: var(--ot-s-6);
  border: 1px solid var(--ot-border);
  border-block-end-width: 2px;
  border-radius: var(--ot-r-xs);
  background: var(--ot-surface-2);
  font: 600 var(--ot-t-xs) / 1 var(--ot-font-en);
  color: var(--ot-text-faint);
  pointer-events: none;
}

.bar__search:focus-within .bar__key {
  opacity: 0;
}

/* A finger has no "/" to press. */
@media (hover: none) and (pointer: coarse) {
  .bar__key {
    display: none;
  }
}

/* ---- The order, the filters ---- */

.bar__sort {
  position: relative;
  display: flex;
  align-items: center;
}

.bar__sort > i {
  position: absolute;
  inset-inline-start: var(--ot-s-3);
  color: var(--ot-text-faint);
  pointer-events: none;
}

.bar__sort .ot-input {
  --ot-pad-start: calc(var(--ot-s-3) * 2 + 1.1em);

  inline-size: auto;
  min-inline-size: 180px;
}

.bar__filter.is-on {
  border-color: var(--ot-brand-400);
  background: var(--ot-brand-50);
  color: var(--ot-brand-700);
}

.bar__badge {
  display: inline-grid;
  place-items: center;
  min-inline-size: var(--ot-s-5);
  block-size: var(--ot-s-5);
  padding-inline: var(--ot-s-1);
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-600);
  font-size: var(--ot-t-2xs);
  font-weight: 700;
  color: var(--ot-on-brand);
  animation: ot-pop var(--ot-d-base) var(--ot-ease-spring) both;
}

.bar__shown {
  margin: 0;
  margin-inline-start: auto;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-faint);
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}

@container register (max-width: 720px) {
  .bar__line {
    padding: var(--ot-s-3) var(--ot-s-4);
  }

  .bar__search {
    flex-basis: 100%;
  }

  /* The order is chosen among the filters, where there are any. */
  .bar__sort:has(~ .bar__filter) {
    display: none;
  }
}
</style>
