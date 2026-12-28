<template>
  <table class="ot-table ot-reg">
    <thead>
      <tr>
        <th scope="col">{{ t(`${KEY}.facts.teacher`) }}</th>
        <th scope="col" class="is-specialization">{{ t(`${KEY}.facts.specialization`) }}</th>
        <th scope="col" class="is-load">{{ t(`${KEY}.facts.load`) }}</th>
        <th scope="col" class="is-courses">{{ t(`${KEY}.facts.courses`) }}</th>
        <th scope="col" class="is-week">{{ t(`${KEY}.facts.week`) }}</th>
        <th scope="col" class="is-state">{{ t(`${KEY}.facts.state`) }}</th>
      </tr>
    </thead>
    <tbody v-for="group in groups" :key="group.key">
      <tr class="ot-reg__group">
        <th colspan="6" scope="rowgroup" :style="{ '--tint': group.tint }">
          <div class="ot-reg__bar">
            <span class="ot-reg__dot" aria-hidden="true"></span>
            <span class="ot-reg__heading">{{ group.title }}</span>
            <span v-if="group.sub" class="ot-reg__sub">{{ group.sub }}</span>
            <span class="ot-reg__tally">
              {{ counted(`${KEY}.shown`, group.size) }} ·
              {{ counted(`${KEY}.hours`, group.hours, { zero: true }) }}
            </span>
            <AppButton
              v-if="canCreate && group.key !== 'none'"
              :aria-label="t(`${KEY}.newIn`, { name: group.title })"
              icon="bi bi-person-plus"
              size="small"
              @click="emit('create', group.key)"
            >
              {{ t(`${KEY}.new`) }}
            </AppButton>
          </div>
        </th>
      </tr>
      <tr
        v-for="(view, index) in group.rows"
        :key="view.id"
        class="ot-reg__row"
        :class="{ 'is-open': openId === view.id }"
        :data-row="view.id"
        :style="{ '--i': index }"
        @click="emit('open', view.id)"
      >
        <td>
          <span class="who">
            <button
              type="button"
              class="ot-reg__title name"
              :aria-label="t(`${KEY}.openDetails`, { name: view.name })"
            >
              {{ view.name }}
            </button>
            <span
              v-if="view.missing.length"
              class="ot-badge"
              :class="RECORD_LOOK"
              :title="missing(view)"
              >{{ t(`${KEY}.record.incomplete`) }}</span
            >
          </span>
          <span class="ot-reg__under" dir="ltr">{{ view.email }}</span>
        </td>
        <td class="is-specialization">
          <span class="ot-reg__title is-light">{{
            view.specialization || t(`${KEY}.noSpecialization`)
          }}</span>
          <span class="ot-reg__under">{{ rank(view) }}</span>
        </td>
        <td :class="{ 'ot-lack': view.state === 'over' }">
          {{ load(view) }}
          <span class="ot-reg__under">{{ sections(view) }}</span>
        </td>
        <td :class="{ 'ot-lack': view.lacks.includes('noCourses') }">{{ courses(view) }}</td>
        <td class="is-week" :class="{ 'is-faint': view.week !== 'submitted' }">{{ week(view) }}</td>
        <td><TeacherBadge :state="view.state" /></td>
      </tr>
    </tbody>
  </table>
</template>

<script setup>
import AppButton from '@/components/common/AppButton.vue'
import { RECORD_LOOK } from '@/features/instructors/lib/teacherView'
import { useTeacherWords } from '@/features/instructors/model/composables/useTeacherWords'
import TeacherBadge from '@/features/instructors/ui/components/register/TeacherBadge.vue'

/**
 * The teachers as a table: a row each under their department, their values in
 * words. A department's heading has the press for a new teacher in it; a row
 * pressed opens the teacher beside the table.
 */
const KEY = 'pages.teachers'

defineProps({
  /** @type {Array<{ key: string, title: string, sub: string, tint: string, rows: any[], hours: number }>} */
  groups: { type: Array, required: true },
  openId: { type: String, default: '' },
  canCreate: { type: Boolean, default: false },
})
const emit = defineEmits(['open', 'create'])

const { t, counted, load, sections, courses, week, rank, missing } = useTeacherWords()
</script>

<style scoped>
.is-specialization {
  inline-size: 210px;
}

.is-load {
  inline-size: 150px;
}

.is-courses {
  inline-size: 112px;
}

.is-week {
  inline-size: 128px;
}

.is-state {
  inline-size: 160px;
}

.who {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-1) var(--ot-s-2);
}

/* The name is the row's button, for the keyboard and for a reader. */
.name {
  padding: 0;
  border: 0;
  background: none;
  font: inherit;
  font-weight: 600;
  text-align: start;
  cursor: pointer;
}

.name:focus-visible {
  border-radius: var(--ot-r-xs);
  outline: none;
  box-shadow: var(--ot-ring);
}

.is-light {
  font-weight: 400;
}

.is-faint {
  color: var(--ot-text-faint);
}

/* Narrower: what the details say anyway leaves the table. */
@container register (max-width: 980px) {
  .is-specialization,
  .is-week {
    display: none;
  }
}
</style>
