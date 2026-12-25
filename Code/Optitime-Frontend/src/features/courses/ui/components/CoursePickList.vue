<template>
  <div ref="root" class="rp">
    <div class="rp__head">
      <span class="rp__title">{{ title }}</span>
      <button type="button" class="rp__done" @click="emit('close')">{{ doneLabel }}</button>
    </div>
    <label class="rp__search">
      <i class="bi bi-search" aria-hidden="true"></i>
      <input
        ref="input"
        :aria-label="searchLabel"
        :placeholder="searchLabel"
        spellcheck="false"
        type="search"
        :value="query"
        @input="emit('query', $event.target.value)"
        @keydown.esc.prevent="emit('close')"
      />
    </label>
    <ul v-if="choices.length" class="rp__list">
      <li v-for="choice in choices" :key="choice.id">
        <button
          type="button"
          class="pick"
          :class="{ 'is-on': choice.chosen }"
          role="checkbox"
          :aria-checked="choice.chosen ? 'true' : 'false'"
          :disabled="choice.blocked"
          :title="choice.why || ''"
          @click="emit('toggle', choice.id)"
        >
          <span class="pick__box" aria-hidden="true"><i class="bi bi-check2"></i></span>
          <code class="pick__code" dir="ltr">{{ choice.code }}</code>
          <span class="pick__name">{{ choice.name }}</span>
          <span
            v-if="choice.tag"
            class="pick__tag"
            :class="choice.tone === 'hard' ? 'pick__tag--hard' : 'pick__tag--muted'"
          >
            {{ choice.tag }}
          </span>
        </button>
      </li>
    </ul>
    <p v-else class="rp__empty">{{ emptyLabel }}</p>
  </div>
</template>

<script setup>
import { onMounted, ref } from 'vue'
import { intoSight } from '@/lib/motion/intoSight'
import { hasMouse } from '@/lib/useMedia'

/**
 * A searchable list of courses to tick, opened where it is needed: under a
 * requirement's card, under the equivalencies. Each choice says whether it
 * is ticked, whether it can be, and why not.
 */
defineProps({
  title: { type: String, required: true },
  query: { type: String, default: '' },
  /** { id, code, name, chosen, blocked, tag?, tone?: 'hard'|'muted', why? } */
  choices: { type: Array, required: true },
  searchLabel: { type: String, required: true },
  doneLabel: { type: String, required: true },
  emptyLabel: { type: String, required: true },
})
const emit = defineEmits(['toggle', 'query', 'close'])

const root = ref(null)
const input = ref(null)

onMounted(() => {
  intoSight(root.value)
  // With a mouse the search box is ready; a phone keeps its keyboard down.
  if (hasMouse()) input.value?.focus({ preventScroll: true })
})
</script>

<style scoped>
/* The block around it gives the colours (--tone, --tone-ink). */
.rp {
  display: grid;
  overflow: hidden;
  border: 1px solid color-mix(in srgb, var(--tone, var(--ot-brand-600)) 35%, var(--ot-border));
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-md);
  scroll-margin: var(--ot-s-4);
}

.rp__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-3);
  padding: var(--ot-s-2) var(--ot-s-3);
  border-block-end: 1px solid var(--ot-border-soft);
  background: color-mix(in srgb, var(--tone, var(--ot-brand-600)) 7%, var(--ot-surface));
}

.rp__title {
  min-inline-size: 0;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--tone-ink, var(--ot-brand-700));
}

.rp__done {
  flex: none;
  min-block-size: var(--ot-control-sm);
  padding-inline: var(--ot-s-4);
  border: 0;
  border-radius: var(--ot-r-pill);
  background: var(--tone, var(--ot-brand-600));
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-on-brand);
  cursor: pointer;
}

.rp__done:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.rp__search {
  position: relative;
  display: flex;
  align-items: center;
  border-block-end: 1px solid var(--ot-border-soft);
}

.rp__search i {
  position: absolute;
  inset-inline-start: var(--ot-s-3);
  color: var(--ot-text-faint);
  pointer-events: none;
}

.rp__search input {
  inline-size: 100%;
  min-block-size: var(--ot-control);
  padding-inline: calc(var(--ot-s-3) * 2 + 1em) var(--ot-s-3);
  border: 0;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.rp__search input:focus {
  outline: none;
  background: var(--ot-surface-2);
}

.rp__list {
  display: grid;
  max-block-size: 280px;
  margin: 0;
  padding: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
  list-style: none;
}

.rp__list > li + li {
  border-block-start: 1px solid var(--ot-border-soft);
}

.rp__empty {
  margin: 0;
  padding: var(--ot-s-3);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-faint);
}

.pick {
  display: flex;
  align-items: center;
  gap: var(--ot-s-2);
  inline-size: 100%;
  padding: var(--ot-s-2) var(--ot-s-3);
  border: 0;
  background: transparent;
  font: inherit;
  text-align: start;
  cursor: pointer;
  transition: background-color var(--ot-d-fast) var(--ot-ease);
}

.pick:disabled {
  cursor: not-allowed;
  opacity: 0.55;
}

.pick:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

.pick__box {
  display: grid;
  flex: none;
  place-items: center;
  inline-size: var(--ot-s-5);
  block-size: var(--ot-s-5);
  border: 1.5px solid var(--ot-border-control);
  border-radius: var(--ot-r-xs);
  font-size: var(--ot-t-sm);
  color: transparent;
  transition:
    background-color var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.pick.is-on .pick__box {
  border-color: var(--tone, var(--ot-brand-600));
  background: var(--tone, var(--ot-brand-600));
  color: var(--ot-on-brand);
}

.pick__code {
  flex: none;
  font: 600 var(--ot-t-xs) / 1.6 var(--ot-font-en);
  color: var(--tone-ink, var(--ot-brand-700));
}

.pick__name {
  flex: 1;
  min-inline-size: 0;
  overflow: hidden;
  font-size: var(--ot-t-sm);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.pick__tag {
  flex: none;
  padding: 0 var(--ot-s-2);
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  line-height: 1.8;
}

.pick__tag--muted {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.pick__tag--hard {
  background: var(--ot-danger-wash);
  color: var(--ot-danger);
}

@media (hover: hover) and (pointer: fine) {
  .pick:hover:not(:disabled) {
    background: var(--ot-surface-2);
  }
}
</style>
