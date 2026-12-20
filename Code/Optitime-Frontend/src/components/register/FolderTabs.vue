<template>
  <nav v-if="tabs.length > 1" class="tabs" :aria-label="label || t('common.register.colleges')">
    <div ref="row" class="tabs__row" :style="{ '--tint': here?.color || 'var(--ot-seal)' }">
      <span class="tabs__sheet" aria-hidden="true"></span>
      <button
        v-for="(tab, index) in all"
        :key="tab.id"
        type="button"
        class="tabs__tab"
        :aria-pressed="chosen === tab.id ? 'true' : 'false'"
        :style="{ '--i': index, '--dot': tab.color || 'var(--ot-seal)' }"
        @click="emit('pick', tab.id)"
      >
        <span class="tabs__dot" aria-hidden="true"></span>
        <span class="tabs__name">{{ tab.name }}</span>
        <span v-if="tab.count !== undefined" class="tabs__count">{{ number(tab.count) }}</span>
      </button>
    </div>
  </nav>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { number } from '@/lib/formats'
import { useGlide } from '@/lib/motion/useGlide'
import { useChosenInSight } from '@/lib/useChosenInSight'

/**
 * The colleges as the dividers of a folder, standing on the register's sheet:
 * the chosen one is of the sheet's own paper, which glides to it.
 */
const props = defineProps({
  /** @type {Array<{ id: string, name: string, color: string, count?: number }>} */
  tabs: { type: Array, required: true },
  /** How many there are in all, on a first divider for all of them; without it there is none. */
  total: { type: Number, default: undefined },
  chosen: { type: String, default: '' },
  label: { type: String, default: '' },
})
const emit = defineEmits(['pick'])

const { t, locale } = useI18n()

const all = computed(() =>
  props.total === undefined
    ? props.tabs
    : [
        { id: '', name: t('common.register.allColleges'), color: '', count: props.total },
        ...props.tabs,
      ],
)
const here = computed(() => props.tabs.find((tab) => tab.id === props.chosen))

const row = ref(null)
// Their order may change under the chosen one.
const source = () => [props.chosen, locale.value, all.value]
useGlide(row, '[aria-pressed="true"]', source)
useChosenInSight(row, '[aria-pressed="true"]', source)
</script>

<style scoped>
.tabs {
  position: relative;
  z-index: 1;
  margin-block-end: -1px;
}

.tabs__row {
  position: relative;
  display: flex;
  gap: var(--ot-s-1);
  padding-inline: var(--ot-s-3);
  overflow-x: auto;
  scrollbar-width: none;
  isolation: isolate;
}

.tabs__row::-webkit-scrollbar {
  display: none;
}

/* The chosen divider: the sheet's paper, its college's colour along the top. */
.tabs__sheet {
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  z-index: -1;
  inline-size: var(--w, 0);
  border: 1px solid var(--ot-border);
  border-block-end: 0;
  border-start-start-radius: var(--ot-r-md);
  border-start-end-radius: var(--ot-r-md);
  background: var(--ot-surface);
  transform: translateX(var(--x, 0));
}

.tabs__sheet::before {
  content: '';
  position: absolute;
  inset-block-start: -1px;
  inset-inline: -1px;
  block-size: var(--ot-rule);
  border-start-start-radius: var(--ot-r-md);
  border-start-end-radius: var(--ot-r-md);
  background: var(--tint);
  transition: background-color var(--ot-d-slow) var(--ot-ease);
}

.tabs__row[data-placed] .tabs__sheet {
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
  padding: var(--ot-s-2) var(--ot-s-4);
  border: 0;
  border-start-start-radius: var(--ot-r-md);
  border-start-end-radius: var(--ot-r-md);
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
  white-space: nowrap;
  cursor: pointer;
  transition: color var(--ot-d-fast) var(--ot-ease);
  animation: ot-settle var(--ot-d-stage) var(--ot-ease-out) both;
  animation-delay: calc(min(var(--i), 8) * var(--ot-stagger));
}

.tabs__tab[aria-pressed='true'] {
  color: var(--ot-text);
}

.tabs__tab:focus-visible {
  outline: none;
  box-shadow: inset var(--ot-ring);
}

.tabs__dot {
  inline-size: var(--ot-s-2);
  block-size: var(--ot-s-2);
  border-radius: 50%;
  background: var(--dot);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--dot) 18%, transparent);
}

.tabs__count {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

@media (hover: hover) and (pointer: fine) {
  .tabs__tab:hover {
    color: var(--ot-text);
  }
}

@media (max-width: 640px) {
  .tabs__row {
    padding-inline: var(--ot-s-2);
  }

  .tabs__tab {
    padding-inline: var(--ot-s-3);
  }
}

@media (prefers-reduced-motion: reduce) {
  .tabs__tab {
    animation: none;
  }
}
</style>
