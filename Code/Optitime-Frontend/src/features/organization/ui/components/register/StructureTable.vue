<template>
  <table class="ot-table ot-reg">
    <thead>
      <tr>
        <th scope="col" class="is-code">{{ t(`${KEY}.facts.code`) }}</th>
        <th scope="col" class="is-name">{{ t(`${KEY}.facts.name`) }}</th>
        <th scope="col" class="is-leader">{{ t(`${KEY}.facts.leader`) }}</th>
        <th
          v-for="(figure, at) in FIGURES[side]"
          :key="figure"
          scope="col"
          class="is-figure is-num"
          :class="{ 'is-more': at }"
        >
          {{ t(`${KEY}.facts.${figure}`) }}
        </th>
        <th scope="col" class="is-state">{{ t(`${KEY}.facts.state`) }}</th>
      </tr>
    </thead>
    <tbody v-for="group in groups" :key="group.key">
      <tr
        v-for="(view, index) in group.rows"
        :key="view.id"
        class="ot-reg__row"
        :class="{ 'is-open': openKey === keyOf(view), 'is-lead': !view.depth }"
        :data-row="view.id"
        :style="{
          '--i': index,
          '--depth': Math.min(view.depth, 4),
          '--tint': view.tint || 'var(--ot-border-strong)',
        }"
        @click="emit('open', keyOf(view))"
      >
        <td>
          <button
            type="button"
            class="ot-code"
            dir="ltr"
            :aria-label="t(`${KEY}.openDetails`, { name: `${view.code} ${view.name}` })"
          >
            {{ view.code }}
          </button>
        </td>
        <td class="name">
          <span class="ot-reg__title">
            <span v-if="!view.depth" class="ot-reg__dot" aria-hidden="true"></span>
            {{ view.name }}
          </span>
          <span v-if="under(view)" class="ot-reg__under">{{ under(view) }}</span>
        </td>
        <td><StructureLeader :view="view" /></td>
        <td
          v-for="(figure, at) in FIGURES[side]"
          :key="figure"
          class="is-num"
          :class="{ 'is-more': at }"
        >
          {{ number(view.counts[figure] ?? 0) }}
        </td>
        <td><StructureBadge :view="view" /></td>
      </tr>
    </tbody>
  </table>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { keyOf } from '@/features/organization/lib/structureRegister'
import StructureBadge from '@/features/organization/ui/components/register/StructureBadge.vue'
import StructureLeader from '@/features/organization/ui/components/register/StructureLeader.vue'
import { number } from '@/lib/formats'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

/**
 * The structure as a table: each faculty with its departments under it, each
 * office with the ones under it, a step in for each level. A row pressed opens
 * its details beside it.
 */
const KEY = 'pages.organization'
/** The figures each side counts. */
const FIGURES = { academic: ['programs', 'students', 'teachers'], units: ['children', 'members'] }

defineProps({
  /** @type {Array<{ key: string, rows: any[] }>} */
  groups: { type: Array, required: true },
  openKey: { type: String, default: '' },
  side: { type: String, required: true },
})
const emit = defineEmits(['open'])

const { t } = useI18n()
const counted = useCounted()

/** A faculty says how many departments it has; an office where it is. */
const under = (view) =>
  view.kind === 'faculty'
    ? counted(`${KEY}.departments`, view.counts.departments ?? 0, { zero: true })
    : view.kind === 'unit' && view.row.building
      ? localName(view.row.building)
      : ''
</script>

<style scoped>
.is-code {
  inline-size: 124px;
}

/* The name and who leads it share what the figures leave. */
.is-name {
  inline-size: 55%;
}

.is-leader {
  inline-size: 45%;
}

.is-figure {
  inline-size: 92px;
}

.is-state {
  inline-size: 168px;
}

/* Each level a step in; the head of a branch in its faculty's colour, a step heavier. */
.name {
  padding-inline-start: calc(var(--ot-s-3) + var(--depth) * var(--ot-s-5));
}

.is-lead:not(.is-open) {
  background: color-mix(in srgb, var(--tint) 6%, var(--ot-surface-2));
}

.is-lead .ot-reg__title {
  font-weight: 700;
}

.is-lead .ot-reg__dot {
  margin-inline-end: var(--ot-s-2);
}

/* Narrower: the figures the details say anyway leave the table. */
@container register (max-width: 1000px) {
  .is-more {
    display: none;
  }
}
</style>
