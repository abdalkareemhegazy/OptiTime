<template>
  <section v-for="part in parts" :key="part.key" class="part">
    <h3 class="ot-cards__head part__head" :style="{ '--tint': part.tint }">
      <span class="ot-reg__dot" aria-hidden="true"></span>
      <span class="ot-reg__heading">{{ part.title }}</span>
      <span class="ot-reg__sub">{{ part.sub }}</span>
      <span class="ot-reg__tally">{{ part.tally }}</span>
    </h3>
    <p
      v-for="row in part.rows"
      :key="row.code"
      class="part__note"
      :class="{ 'is-error': row.error }"
    >
      {{ say(row) }}
    </p>
    <ul class="ot-cards__list">
      <li v-for="(course, index) in part.courses" :key="course.id" :style="{ '--i': index }">
        <button
          type="button"
          class="ot-card part__row"
          :class="{ 'is-open': chosen?.id === course.id }"
          :data-row="course.id"
          @click="choose(course.id)"
        >
          <span class="ot-code" dir="ltr">{{ course.code }}</span>
          <span class="part__name">
            <span class="ot-card__name">{{ course.name }}</span>
            <span v-if="course.lacks.length" class="part__lack">{{
              sayLack(course, course.lacks[0])
            }}</span>
          </span>
          <span class="part__where">{{ where(course) }}</span>
          <span class="part__hours">{{
            counted('pages.plans.hours', course.hours ?? 0, { zero: true })
          }}</span>
        </button>
      </li>
      <li v-if="!part.courses.length" class="part__none">{{ t(`${KEY}.none`) }}</li>
    </ul>
  </section>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { usePlanReport } from '@/features/plans/model/composables/usePlanReport'
import { usePlanWords } from '@/features/plans/model/composables/usePlanWords'
import { useRequirementWords } from '@/features/requirements/model/composables/useRequirementWords'
import { useRequirements } from '@/features/requirements/model/composables/useRequirementsMap'
import { useCounted } from '@/lib/useCounted'

/**
 * The plan's courses in words: under each requirement group with the hours it
 * holds and asks, or under each term with its load. A row pressed opens the
 * course beside it.
 */
const KEY = 'pages.plans.table'
const TINTS = { true: 'var(--ot-brand-600)', false: 'var(--ot-seal)' }

const props = defineProps({
  /** 'group' or 'term'. */
  by: { type: String, required: true },
})

const { t } = useI18n()
const counted = useCounted()
const { say } = usePlanReport()
const { groupHolds } = usePlanWords()
const { stageOf } = useRequirementWords()
const { map, groups, visible, chosen, choose, sayLack } = useRequirements()

const hours = (count) => counted('pages.plans.hours', count, { zero: true })
const parts = computed(() => {
  if (props.by === 'group') {
    return groups.value.map((group) => ({
      key: group.id,
      title: group.name,
      sub: t(`${KEY}.${group.required ? 'required' : 'elective'}`),
      tally: groupHolds(group, group.held),
      tint: TINTS[group.required],
      rows: group.rows,
      courses: group.shown,
    }))
  }
  return map.value.terms.map((term) => ({
    key: `${term.stage}`,
    title: stageOf(term.stage),
    sub: term.electives ? counted('pages.plans.terms.electives', term.electives) : '',
    tally: hours(term.hours),
    tint: term.heavy ? 'var(--ot-warning)' : 'var(--ot-border-strong)',
    rows: [],
    courses: term.courses.filter((course) => visible.value.includes(course)),
  }))
})

/** In a group, its term; in a term, its group. */
const where = (course) =>
  props.by === 'group' ? stageOf(course.stage) : (course.group?.name ?? '')
</script>

<style scoped>
.part__head {
  flex-wrap: wrap;
}

.part__note {
  margin: 0;
  padding: var(--ot-s-2) var(--ot-s-4);
  border-block-end: 1px solid var(--ot-border-soft);
  font-size: var(--ot-t-sm);
  color: var(--ot-warning-strong, var(--ot-text-muted));
}

.part__note.is-error {
  font-weight: 600;
  color: var(--ot-danger);
}

.part__row {
  grid-template-columns: auto minmax(0, 1fr) auto auto;
  align-items: center;
  gap: var(--ot-s-3);
}

.part__name {
  display: grid;
  min-inline-size: 0;
}

.part__name > * {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.part__lack {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-danger);
}

.part__where,
.part__hours {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  white-space: nowrap;
}

.part__hours {
  min-inline-size: 64px;
  text-align: end;
}

.part__none {
  padding: var(--ot-s-3) var(--ot-s-4);
  font-size: var(--ot-t-sm);
  color: var(--ot-text-faint);
}

/* A phone: where it stands goes under its name. */
@container register (max-width: 560px) {
  .part__row {
    grid-template-columns: auto minmax(0, 1fr) auto;
  }

  .part__where {
    display: none;
  }
}
</style>
