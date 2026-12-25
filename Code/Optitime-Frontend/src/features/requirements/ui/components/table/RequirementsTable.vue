<template>
  <table class="ot-table ot-reg">
    <thead>
      <tr>
        <th scope="col" class="is-code">{{ t(`${KEY}.code`) }}</th>
        <th scope="col" class="is-course">{{ t(`${KEY}.course`) }}</th>
        <th scope="col" class="is-needs">{{ t(`${KEY}.needs`) }}</th>
        <th scope="col" class="is-opens">{{ t(`${KEY}.opens`) }}</th>
        <th scope="col" class="is-after">{{ t(`${KEY}.after`) }}</th>
      </tr>
    </thead>
    <tbody v-for="group in groups" :key="group.key">
      <tr class="ot-reg__group">
        <th colspan="5" scope="rowgroup">
          <span class="ot-reg__heading">{{ group.name }}</span>
          <span class="ot-reg__tally">{{ counted(COURSES, group.courses.length) }}</span>
        </th>
      </tr>
      <tr
        v-for="(course, index) in group.courses"
        :key="course.id"
        class="ot-reg__row"
        :class="{ 'is-open': openId === course.id }"
        :style="{ '--i': index }"
        @click="emit('open', course.id)"
      >
        <td>
          <button
            type="button"
            class="ot-code"
            dir="ltr"
            :aria-label="t(`${KEY}.pathOf`, { course: `${course.code} ${course.name}` })"
          >
            {{ course.code }}
          </button>
        </td>
        <td>
          <span class="ot-reg__title">{{ course.name }}</span>
          <span v-for="lack in course.lacks" :key="lack" class="is-line ot-lack">
            {{ t(`pages.requirements.lacks.${lack}`) }}
          </span>
        </td>
        <td class="is-needs"><NeedsSaid :course="course" /></td>
        <td :class="{ 'is-none': !course.opens.length }">
          {{ counted(COURSES, course.opens.length, { zero: true }) }}
        </td>
        <td class="is-after" :class="{ 'is-none': !course.after.size }">
          {{ counted(COURSES, course.after.size, { zero: true }) }}
        </td>
      </tr>
    </tbody>
  </table>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import NeedsSaid from '@/features/requirements/ui/components/table/NeedsSaid.vue'
import { useCounted } from '@/lib/useCounted'

/** The courses a year after another: what each needs before it, in words, and how many it opens. */
const KEY = 'pages.requirements.table'
const COURSES = 'pages.requirements.courses'

defineProps({
  /** @type {Array<{ key: string, name: string, courses: any[] }>} */
  groups: { type: Array, required: true },
  openId: { type: String, default: '' },
})
const emit = defineEmits(['open'])

const { t } = useI18n()
const counted = useCounted()
</script>

<style scoped>
.ot-reg {
  --tint: var(--ot-brand-500);
}

.is-code {
  inline-size: 104px;
}

/* The course and what it needs halve what the figures leave. */
.is-course,
.is-needs {
  inline-size: 50%;
}

.is-opens,
.is-after {
  inline-size: 124px;
}

td {
  vertical-align: top;
}

td.is-none {
  color: var(--ot-text-faint);
}

.is-line {
  display: block;
  font-size: var(--ot-t-xs);
}

/* Beside an open course there is less room: how far a path goes is said there. */
@container desk (max-width: 820px) {
  .is-after {
    display: none;
  }
}
</style>
