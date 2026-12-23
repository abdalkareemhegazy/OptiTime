<template>
  <table class="ot-table ot-reg">
    <thead>
      <tr>
        <th scope="col" class="is-code">{{ t(`${KEY}.facts.code`) }}</th>
        <th scope="col">{{ t(`${KEY}.facts.name`) }}</th>
        <th scope="col" class="is-degree">{{ t(`${KEY}.facts.degree`) }}</th>
        <th scope="col" class="is-hours is-num">{{ t(`${KEY}.facts.hours`) }}</th>
        <th scope="col" class="is-length">{{ t(`${KEY}.facts.length`) }}</th>
        <th scope="col" class="is-students is-num">{{ t(`${KEY}.facts.students`) }}</th>
        <th scope="col" class="is-plan">{{ t(`${KEY}.facts.plan`) }}</th>
        <th scope="col" class="is-state">{{ t(`${KEY}.facts.state`) }}</th>
      </tr>
    </thead>
    <tbody v-for="group in groups" :key="group.key">
      <tr class="ot-reg__group">
        <th colspan="8" scope="rowgroup" :style="{ '--tint': group.tint }">
          <span class="ot-reg__dot" aria-hidden="true"></span>
          <span class="ot-reg__heading">{{ group.title }}</span>
          <span class="ot-reg__tally">
            {{ counted(`${KEY}.shown`, group.size) }} ·
            {{ counted(`${KEY}.students`, group.students, { zero: true }) }}
          </span>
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
          <button
            type="button"
            class="ot-code"
            dir="ltr"
            :aria-label="t(`${KEY}.openDetails`, { program: `${view.code} ${view.name}` })"
          >
            {{ view.code }}
          </button>
        </td>
        <td>
          <span class="ot-reg__title">{{ view.name }}</span>
          <span class="ot-reg__under">{{
            t(`${KEY}.ofDepartment`, { department: view.departmentName })
          }}</span>
        </td>
        <td class="is-degree">{{ t(`${KEY}.degree.${view.degree}`) }}</td>
        <td class="is-hours is-num">{{ view.hours }}</td>
        <td class="is-length">
          {{ counted(`${KEY}.years`, view.years) }}
          <span class="ot-reg__under">{{
            t(`${KEY}.atMost`, { years: counted(`${KEY}.years`, view.longestYears) })
          }}</span>
        </td>
        <td class="is-students is-num">{{ number(view.students) }}</td>
        <td>
          <span v-if="view.plan" class="ot-code" dir="ltr">{{ view.plan.code }}</span>
          <span v-else :class="{ 'ot-lack': view.isOpen }">{{ t(`${KEY}.noPlan`) }}</span>
        </td>
        <td><ProgramBadge :view="view" /></td>
      </tr>
      <tr v-for="department in group.bare" :key="department.id" class="bare">
        <td>
          <span class="ot-code" dir="ltr">{{ department.code }}</span>
        </td>
        <td colspan="7">
          <div class="ot-reg__bar">
            <span>
              <span class="ot-reg__title">{{ localName(department) }}</span>
              <span class="ot-reg__under ot-lack">{{ t(`${KEY}.bare`) }}</span>
            </span>
            <AppButton
              v-if="canCreate"
              icon="bi bi-plus-lg"
              size="small"
              @click="emit('create', department.id)"
            >
              {{ t(`${KEY}.addTo`) }}
            </AppButton>
          </div>
        </td>
      </tr>
    </tbody>
  </table>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import ProgramBadge from '@/features/programs/ui/components/register/ProgramBadge.vue'
import { number } from '@/lib/formats'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

/**
 * The programmes as a table: a row each under its college, its values said in
 * words, then the college's departments that award nothing yet. A row pressed
 * opens the programme's details beside it.
 */
const KEY = 'pages.programs'

defineProps({
  /** @type {Array<{ key: string, title: string, tint: string, rows: any[], bare: any[], students: number }>} */
  groups: { type: Array, required: true },
  openId: { type: String, default: '' },
  canCreate: { type: Boolean, default: false },
})
const emit = defineEmits(['open', 'create'])

const { t } = useI18n()
const counted = useCounted()
</script>

<style scoped>
.is-code {
  inline-size: 124px;
}

.is-degree {
  inline-size: 112px;
}

.is-hours {
  inline-size: 84px;
}

.is-length {
  inline-size: 132px;
}

.is-students {
  inline-size: 92px;
}

.is-plan {
  inline-size: 152px;
}

.is-state {
  inline-size: 152px;
}

/* A department that awards nothing yet: the press for its first at the end of its line. */
.bare .ot-reg__bar {
  justify-content: space-between;
}

/* Narrower: what the details say anyway leaves the table. */
@container register (max-width: 1000px) {
  .is-degree,
  .is-length {
    display: none;
  }
}

@container register (max-width: 800px) {
  .is-hours,
  .is-students {
    display: none;
  }
}
</style>
