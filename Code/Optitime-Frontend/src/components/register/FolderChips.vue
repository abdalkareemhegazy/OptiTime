<template>
  <div
    v-if="folder && folder.departments.length > 1"
    ref="row"
    :key="folder.id"
    class="chips"
    role="group"
    :aria-label="t('common.register.departments', { college: folder.name })"
    :style="{ '--tint': folder.color || 'var(--ot-brand-500)' }"
  >
    <button
      v-for="(choice, index) in choices"
      :key="choice.id"
      type="button"
      class="chips__chip"
      :aria-pressed="chosen === choice.id ? 'true' : 'false'"
      :style="{ '--i': index }"
      @click="emit('pick', choice.id)"
    >
      {{ choice.name }}
      <span class="chips__count">{{ number(choice.count) }}</span>
    </button>
  </div>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { number } from '@/lib/formats'
import { useChosenInSight } from '@/lib/useChosenInSight'

/** The chosen college's departments, under its divider: one at a time, or all of them. */
const props = defineProps({
  /**
   * The chosen college, or nothing while all of them are shown.
   *
   * @type {{ id: string, name: string, color: string, departments: Array<{ id: string, name: string, count: number }> } | undefined}
   */
  folder: { type: Object, default: undefined },
  chosen: { type: String, default: '' },
  /** One at a time only: there is no showing all of them. */
  one: { type: Boolean, default: false },
})
const emit = defineEmits(['pick'])

const { t } = useI18n()

const choices = computed(() => {
  const { departments } = props.folder
  if (props.one) return departments
  const count = departments.reduce((sum, item) => sum + item.count, 0)
  return [{ id: '', name: t('common.register.allDepartments'), count }, ...departments]
})

const row = ref(null)
useChosenInSight(row, '[aria-pressed="true"]', () => props.chosen)
</script>

<style scoped>
.chips {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-2);
  padding: var(--ot-s-3) var(--ot-s-5);
  border-block-end: 1px solid var(--ot-border-soft);
  background: color-mix(in srgb, var(--tint) 5%, var(--ot-surface));
}

.chips__chip {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-2);
  min-block-size: var(--ot-control-sm);
  padding-inline: var(--ot-s-3);
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    background-color var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
  animation: ot-settle var(--ot-d-slow) var(--ot-ease-out) both;
  animation-delay: calc(min(var(--i), 8) * var(--ot-stagger));
}

.chips__count {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

.chips__chip[aria-pressed='true'] {
  border-color: var(--tint);
  background: color-mix(in srgb, var(--tint) 12%, var(--ot-surface));
  color: var(--ot-text);
}

.chips__chip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@media (hover: hover) and (pointer: fine) {
  .chips__chip:hover {
    border-color: var(--tint);
    color: var(--ot-text);
  }
}

@media (max-width: 640px) {
  .chips {
    flex-wrap: nowrap;
    padding-inline: var(--ot-s-4);
    overflow-x: auto;
    scrollbar-width: none;
  }

  .chips__chip {
    flex: none;
  }
}

@media (prefers-reduced-motion: reduce) {
  .chips__chip {
    animation: none;
  }
}
</style>
