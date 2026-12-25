<template>
  <section class="secs" :aria-label="t(`${KEY}.sectionsTitle`)">
    <p v-if="!view.sectionsCount" class="secs__none">{{ t(`${ROW}.noSections`) }}</p>
    <table v-else class="ot-table secs__table">
      <thead>
        <tr>
          <th scope="col">{{ t(`${KEY}.section`) }}</th>
          <th scope="col">{{ t(`${KEY}.type`) }}</th>
          <th scope="col" class="is-num">{{ t(`${KEY}.seats`) }}</th>
          <th scope="col" class="is-num">{{ t(`${KEY}.meetings`) }}</th>
          <th scope="col">{{ t(`${KEY}.teacher`) }}</th>
        </tr>
      </thead>
      <tbody>
        <tr
          v-for="(section, index) in ordered"
          :key="section.id"
          :class="{ 'is-wrong': problemsOf(section).length }"
          :style="{ '--i': index }"
        >
          <td class="secs__name">{{ section.name }}</td>
          <td>
            <span class="secs__type" :class="`is-${section.type}`">
              {{ t(`${PAGE}.sectionTypes.${section.type}`) }}
            </span>
          </td>
          <td class="is-num">{{ section.capacity }}</td>
          <td class="is-num">{{ section.meetings }}</td>
          <td>
            <span v-if="section.teachers.length" class="secs__people">
              <span
                v-for="person in section.teachers"
                :key="person.id"
                class="secs__person"
                :class="{ 'is-off': !person.isActive }"
              >
                {{ person.name || '—' }}
                <small v-if="!person.isActive">{{ t(`${CARD}.off`) }}</small>
                <small v-else-if="person.over" class="is-over">{{ t(`${CARD}.over`) }}</small>
              </span>
            </span>
            <span v-for="problem in problemsOf(section)" :key="problem" class="secs__problem">
              {{ problem }}
            </span>
          </td>
        </tr>
      </tbody>
    </table>
    <div class="secs__foot">
      <span v-if="view.cancelledCount" class="secs__cancelled">
        {{ t(`${CARD}.cancelled`, { count: view.cancelledCount }) }}
      </span>
      <AppButton
        v-if="can.sections.value && term"
        :arrow="true"
        tag="RouterLink"
        variant="quiet"
        :to="{ path: '/coordinator/sections', query: { course: view.code, semester: term.id } }"
      >
        {{ t(`${CARD}.openSections`) }}
      </AppButton>
    </div>
  </section>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { useRegister } from '@/features/courses/model/composables/useCourseRegister'

/** The course's sections held this term, a row each: kind, seats, lectures, teachers, and what is wrong. */
const KEY = 'pages.coursesManagement.register.details'
const CARD = 'pages.coursesManagement.register.card'
const ROW = 'pages.coursesManagement.register.row'
const PAGE = 'pages.coursesManagement'

const props = defineProps({ view: { type: Object, required: true } })

const { t } = useI18n()
const { departmentIndex, can, term } = useRegister()

const limitOf = (type) => departmentIndex.value.get(props.view.departmentId)?.seats[type] ?? 0

/** What is wrong with a section, in words. */
function problemsOf(section) {
  return [
    section.noTeacher && t(`${ROW}.noTeacher`),
    section.teachersOff && t(`${CARD}.teachersOff`),
    section.noLab && t(`${CARD}.noLab`),
    section.tooBig && t(`${CARD}.tooBig`, { count: limitOf(section.type) }),
  ].filter(Boolean)
}

// The wrong ones first: they are what the details were opened for.
const ordered = computed(() =>
  [...props.view.sections].sort(
    (a, b) => Number(problemsOf(b).length > 0) - Number(problemsOf(a).length > 0),
  ),
)
</script>

<style scoped>
.secs {
  display: grid;
  gap: var(--ot-s-3);
  min-inline-size: 0;
}

.secs__none {
  margin: 0;
  font-weight: 600;
  color: var(--ot-danger);
}

.secs__table {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
}

/* The panel scrolls, not the page: its table's head stays where it is. */
.secs__table th {
  position: static;
}

.secs__table tbody tr {
  animation: ot-fade var(--ot-d-slow) var(--ot-ease) both;
  animation-delay: calc(var(--ot-d-base) + min(var(--i), 12) * 18ms);
}

.secs__table tr.is-wrong {
  background: color-mix(in srgb, var(--ot-danger-wash) 60%, var(--ot-surface));
}

.secs__name {
  font-weight: 600;
  white-space: nowrap;
}

.secs__type {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--tone);
}

.secs__type.is-room {
  --tone: var(--ot-brand-600);
}

.secs__type.is-lab {
  --tone: var(--ot-cyan);
}

.secs__people {
  display: flex;
  flex-wrap: wrap;
  gap: var(--ot-s-1) var(--ot-s-3);
}

.secs__person small {
  margin-inline-start: var(--ot-s-1);
  font-size: var(--ot-t-2xs);
  font-weight: 700;
}

.secs__person.is-off {
  color: var(--ot-danger);
}

.secs__person .is-over {
  color: var(--ot-warning);
}

.secs__problem {
  display: block;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-danger);
}

.secs__foot {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-2);
}

.secs__foot:empty {
  display: none;
}

.secs__cancelled {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

/* A narrow panel: each section on its own lines, the table's head left out. */
@container details (max-width: 520px) {
  .secs__table thead {
    display: none;
  }

  .secs__table,
  .secs__table tbody,
  .secs__table tr,
  .secs__table td {
    display: block;
  }

  .secs__table tr {
    display: flex;
    flex-wrap: wrap;
    gap: var(--ot-s-1) var(--ot-s-3);
    padding: var(--ot-s-3);
    border-block-end: 1px solid var(--ot-border-soft);
  }

  .secs__table td {
    padding: 0;
    border: 0;
  }

  .secs__table td:last-child {
    flex-basis: 100%;
  }
}

@media (prefers-reduced-motion: reduce) {
  .secs__table tbody tr {
    animation: none;
  }
}
</style>
