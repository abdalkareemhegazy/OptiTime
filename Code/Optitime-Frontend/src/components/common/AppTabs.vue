<template>
  <div
    ref="row"
    class="tabs"
    :class="{ 'is-flush': flush }"
    role="tablist"
    :aria-label="label"
    @keydown.left.prevent="move(-1)"
    @keydown.right.prevent="move(1)"
  >
    <span class="tabs__line" aria-hidden="true"></span>
    <button
      v-for="(tab, index) in tabs"
      :key="tab.key"
      type="button"
      role="tab"
      class="tabs__tab"
      :aria-selected="model === tab.key ? 'true' : 'false'"
      :aria-controls="panelId || undefined"
      :tabindex="model === tab.key ? 0 : -1"
      @click="model = tab.key"
    >
      <span v-if="steps" class="tabs__step" aria-hidden="true">{{ index + 1 }}</span>
      <i v-else-if="tab.icon" :class="tab.icon" aria-hidden="true"></i>
      <span>{{ tab.label }}</span>
      <span v-if="tab.count !== undefined" class="tabs__count">{{ tab.count }}</span>
      <span v-if="tab.wrong" class="tabs__wrong">
        <span class="ot-visually-hidden">{{ tab.wrong }}</span>
      </span>
    </button>
  </div>
</template>

<script setup>
import { nextTick, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useGlide } from '@/lib/motion/useGlide'
import { useChosenInSight } from '@/lib/useChosenInSight'

/**
 * Tabs: the parts of one thing, a press each. A line glides under the one
 * open; a tab may carry its count, and a red dot when something in it needs
 * correcting (`wrong` says what, to the screen reader). Numbered, they are the
 * steps something is made in. The arrows go the way they point.
 *
 *   <AppTabs v-model="part" :tabs="[{ key: 'card', label: 'Card', count: 3, wrong: '' }]" />
 */
const props = defineProps({
  /** @type {Array<{ key: string, label: string, icon?: string, count?: number, wrong?: string }>} */
  tabs: { type: Array, required: true },
  label: { type: String, default: '' },
  steps: { type: Boolean, default: false },
  /** The panel the tabs open, for the screen reader. */
  panelId: { type: String, default: '' },
  /** Under a side panel's title: the line lies on the head's own rule. */
  flush: { type: Boolean, default: false },
})
const model = defineModel({ type: String, required: true })

const { locale } = useI18n()

const row = ref(null)
const source = () => [model.value, locale.value, props.tabs.length]
useGlide(row, '[aria-selected="true"]', source)
useChosenInSight(row, '[aria-selected="true"]', source)

/** An arrow goes the way it points: in Arabic the next tab is to the left. */
function move(toward) {
  const keys = props.tabs.map((tab) => tab.key)
  const rtl = document.documentElement.dir === 'rtl'
  const at = keys.indexOf(model.value) + (rtl ? -toward : toward)
  model.value = keys[Math.max(0, Math.min(keys.length - 1, at))]
  nextTick(() => row.value?.querySelector('[aria-selected="true"]')?.focus())
}
</script>

<style scoped>
.tabs {
  position: relative;
  display: flex;
  gap: var(--ot-s-1);
  overflow-x: auto;
  scrollbar-width: none;
}

.tabs.is-flush {
  margin-block-end: calc(var(--ot-s-4) * -1);
}

.tabs::-webkit-scrollbar {
  display: none;
}

/* The ink under the open tab, gliding to the next. */
.tabs__line {
  position: absolute;
  inset-block-end: 0;
  inset-inline-start: 0;
  inline-size: var(--w, 0);
  block-size: var(--ot-rule);
  border-radius: var(--ot-r-pill) var(--ot-r-pill) 0 0;
  background: var(--ot-brand-600);
  transform: translateX(var(--x, 0));
}

.tabs[data-placed] .tabs__line {
  transition:
    transform var(--ot-d-slow) var(--ot-ease-drawer),
    inline-size var(--ot-d-slow) var(--ot-ease-drawer);
}

.tabs__tab {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: var(--ot-s-2);
  min-block-size: var(--ot-control);
  padding: var(--ot-s-2) var(--ot-s-3) var(--ot-s-3);
  border: 0;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
  white-space: nowrap;
  cursor: pointer;
  transition: color var(--ot-d-fast) var(--ot-ease);
}

.tabs__tab[aria-selected='true'] {
  color: var(--ot-brand-700);
}

.tabs__tab:focus-visible {
  outline: none;
  border-radius: var(--ot-r-xs);
  box-shadow: inset var(--ot-ring);
}

.tabs__step {
  display: grid;
  place-items: center;
  inline-size: var(--ot-s-5);
  block-size: var(--ot-s-5);
  border-radius: 50%;
  background: var(--ot-surface-3);
  font: 700 var(--ot-t-2xs) / 1 var(--ot-font-en);
  color: var(--ot-text-muted);
  transition:
    background-color var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease);
}

[aria-selected='true'] > .tabs__step {
  background: var(--ot-brand-600);
  color: var(--ot-on-brand);
}

.tabs__count {
  padding: 0 var(--ot-s-2);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-xs);
  font-variant-numeric: tabular-nums;
}

.tabs__wrong {
  inline-size: var(--ot-s-2);
  block-size: var(--ot-s-2);
  border-radius: 50%;
  background: var(--ot-danger);
  box-shadow: 0 0 0 3px var(--ot-danger-wash);
  animation: ot-pop var(--ot-d-base) var(--ot-ease-spring) both;
}

@media (hover: hover) and (pointer: fine) {
  .tabs__tab:hover {
    color: var(--ot-text);
  }
}
</style>
