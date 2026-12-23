<template>
  <section v-for="group in groups" :key="group.key">
    <ul class="ot-cards__list">
      <li
        v-for="(view, index) in group.rows"
        :key="view.id"
        :class="{ 'is-lead': !view.depth }"
        :style="{
          '--i': index,
          '--depth': Math.min(view.depth, 2),
          '--tint': view.tint || 'var(--ot-border-strong)',
        }"
      >
        <button
          type="button"
          class="ot-card"
          :class="{ 'is-open': openKey === keyOf(view) }"
          :data-row="view.id"
          @click="emit('open', keyOf(view))"
        >
          <span class="ot-card__top">
            <span class="ot-code" dir="ltr">{{ view.code }}</span>
            <span class="ot-card__name">{{ view.name }}</span>
          </span>
          <span class="ot-card__facts">
            <StructureLeader :view="view" />
          </span>
          <span class="ot-card__facts">
            <span v-for="figure in FIGURES[side]" :key="figure">
              {{ counted(`${KEY}.${figure}`, view.counts[figure] ?? 0, { zero: true }) }}
            </span>
          </span>
          <span class="ot-card__badges">
            <StructureBadge :view="view" />
            <span v-for="lack in view.lacks" :key="lack" class="ot-badge is-danger is-plain">
              {{ t(`${KEY}.reasons.one.${lack}`) }}
            </span>
          </span>
        </button>
      </li>
    </ul>
  </section>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import { keyOf } from '@/features/organization/lib/structureRegister'
import StructureBadge from '@/features/organization/ui/components/register/StructureBadge.vue'
import StructureLeader from '@/features/organization/ui/components/register/StructureLeader.vue'
import { useCounted } from '@/lib/useCounted'

/** The structure on a phone: a short card each, a step in for each level, the head of a branch in its colour. */
const KEY = 'pages.organization'
const FIGURES = { academic: ['students', 'teachers'], units: ['children', 'members'] }

defineProps({
  groups: { type: Array, required: true },
  openKey: { type: String, default: '' },
  side: { type: String, required: true },
})
const emit = defineEmits(['open'])

const { t } = useI18n()
const counted = useCounted()
</script>

<style scoped>
li {
  padding-inline-start: calc(var(--depth) * var(--ot-s-4));
}

.is-lead .ot-card {
  box-shadow: inset calc(var(--ot-dir) * -1 * var(--ot-rule)) 0 0 var(--tint);
}
</style>
