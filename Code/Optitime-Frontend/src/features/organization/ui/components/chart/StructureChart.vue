<template>
  <section
    class="chart"
    :aria-label="t(`${KEY}.label`, { side: t(`${PAGE}.sides.${shown.side}`) })"
  >
    <p class="chart__hint">
      <i class="bi bi-hand-index" aria-hidden="true"></i>
      <span>{{ t(`${KEY}.${narrowed ? 'hintNarrowed' : 'hint'}`) }}</span>
    </p>

    <div
      ref="tree"
      class="chart__tree"
      :class="{ 'is-spread': spread }"
      :style="{ '--chart-column': `${COLUMN}px` }"
    >
      <div class="chart__root ot-pop">
        <span class="chart__seal" aria-hidden="true"><i class="bi bi-bank2"></i></span>
        <span class="chart__words">
          <b>{{ institution }}</b>
          <small>{{ holds }}</small>
        </span>
      </div>
      <ChartBranches :key="shown.side" :kept="kept" :layout="layout" :level="1" :nodes="roots" />
    </div>
  </section>
</template>

<script setup>
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { columnsOf, treeOf } from '@/features/organization/lib/structureChart'
import { useStructure } from '@/features/organization/model/composables/useStructureRegister'
import ChartBranches from '@/features/organization/ui/components/chart/ChartBranches.vue'
import { useSystemStatusStore } from '@/features/system/model/stores/systemStatus.store'
import { useCounted } from '@/lib/useCounted'
import { useWidth } from '@/lib/useWidth'

/**
 * The side shown, drawn: the institution at the top, then the faculties with
 * their departments under each, or the offices each under the one it belongs
 * to. Side by side where every column has its room; on a phone, or a side too
 * wide for the screen, one list under the next. Narrowing fades what does not
 * match rather than taking it out, so the drawing keeps its shape.
 */
const PAGE = 'pages.organization'
const KEY = `${PAGE}.chart`
/** A column of the level side by side: a box and the room between two. */
const COLUMN = 224

const { t, locale } = useI18n()
const counted = useCounted()
const status = useSystemStatusStore()
const { views, visible, shown, narrowed } = useStructure()

const tree = ref(null)
const width = useWidth(tree)

const side = computed(() => views.value.filter((view) => view.side === shown.side))
const roots = computed(() => treeOf(side.value))
const spread = computed(() => columnsOf(roots.value) * COLUMN <= width.value)
const layout = computed(() => {
  if (!spread.value) return 'stack'
  return roots.value.length > 1 ? 'row' : 'chain'
})
const kept = computed(() => new Set(visible.value.map((view) => view.id)))

const institution = computed(() => status.institutionName(locale.value) || t(`${KEY}.institution`))
const holds = computed(() => {
  const count = (kind) => side.value.filter((view) => view.kind === kind).length
  if (shown.side === 'units') return counted(`${KEY}.units`, count('unit'), { zero: true })
  return [
    counted(`${KEY}.faculties`, count('faculty'), { zero: true }),
    counted(`${PAGE}.departments`, count('department'), { zero: true }),
  ].join(' · ')
})
</script>

<style scoped>
.chart {
  /* The drawing's measures, one each. */
  --chart-ink: color-mix(in srgb, var(--ot-brand-700) 30%, var(--ot-border));
  --chart-weight: 2px;
  --chart-gap: var(--ot-s-8);
  --chart-space: var(--ot-s-4);
  --chart-step: var(--ot-s-3);
  --chart-indent: var(--ot-s-5);
  --chart-tick: var(--ot-s-4);
  --chart-tick-at: var(--ot-s-6);
  --chart-wide: 30rem;
  --chart-beat: 140ms;
  --level: 0;
  display: grid;
  gap: var(--ot-s-4);
  padding: var(--ot-s-5);
}

.chart__hint {
  display: flex;
  align-items: baseline;
  gap: var(--ot-s-2);
  margin: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.chart__tree {
  display: flex;
  flex-direction: column;
  align-items: stretch;
  min-inline-size: 0;
}

.chart__tree.is-spread {
  align-items: center;
}

/* The institution: the one box everything hangs from. */
.chart__root {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  max-inline-size: var(--chart-wide);
  padding: var(--ot-s-3) var(--ot-s-4);
  border-radius: var(--ot-r-lg);
  background: var(--ot-brand-800);
  color: var(--ot-on-brand);
  box-shadow: var(--ot-shadow-sm);
}

.is-spread > .chart__root {
  justify-content: center;
  min-inline-size: calc(var(--chart-column) - var(--chart-space));
}

.chart__seal {
  display: grid;
  flex: none;
  place-items: center;
  inline-size: var(--ot-control);
  block-size: var(--ot-control);
  border-radius: 50%;
  background: color-mix(in srgb, var(--ot-on-brand) 14%, transparent);
  font-size: var(--ot-t-lg);
  color: var(--ot-seal-light);
}

.chart__words {
  display: grid;
  gap: var(--ot-s-half);
}

.chart__words b {
  font-size: var(--ot-t-md);
  line-height: var(--ot-lh-snug);
}

.chart__words small {
  font-size: var(--ot-t-xs);
  color: color-mix(in srgb, var(--ot-on-brand) 76%, transparent);
}

/* A phone: the steps in are smaller, so the boxes keep their room. */
@container register (max-width: 560px) {
  .chart {
    --chart-indent: var(--ot-s-3);
    --chart-tick: var(--ot-s-3);
    padding: var(--ot-s-3);
  }
}
</style>
