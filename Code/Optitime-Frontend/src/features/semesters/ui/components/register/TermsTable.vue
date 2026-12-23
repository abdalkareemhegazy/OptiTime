<template>
  <table class="ot-table ot-reg">
    <thead>
      <tr>
        <th scope="col" class="is-code">{{ t(`${KEY}.facts.code`) }}</th>
        <th scope="col">{{ t(`${KEY}.facts.term`) }}</th>
        <th scope="col" class="is-days">{{ t(`${KEY}.facts.days`) }}</th>
        <th scope="col" class="is-exams">{{ t(`${KEY}.facts.exams`) }}</th>
        <th scope="col" class="is-phase">{{ t(`${KEY}.facts.phase`) }}</th>
        <th scope="col" class="is-holds">{{ t(`${KEY}.facts.holds`) }}</th>
        <th scope="col" class="is-state">{{ t(`${KEY}.facts.state`) }}</th>
      </tr>
    </thead>
    <tbody v-for="group in groups" :key="group.key">
      <tr class="ot-reg__group">
        <th colspan="7" scope="rowgroup" :style="{ '--tint': group.tint }">
          <div class="ot-reg__bar">
            <span class="ot-reg__dot" aria-hidden="true"></span>
            <button
              v-if="group.year && can.viewYears.value"
              type="button"
              class="ot-reg__heading year"
              :class="{ 'is-open': yearId === group.key }"
              :aria-label="t(`${KEY}.year.open`, { code: group.year.code })"
              dir="ltr"
              @click="emit('year', group.key)"
            >
              {{ group.year.code }}
            </button>
            <span v-else class="ot-reg__heading">{{ headingOf(group) }}</span>
            <span v-if="group.year" class="ot-reg__sub">{{ yearLine(group.year) }}</span>
            <span class="ot-reg__tally">{{
              counted(`${KEY}.shown`, group.size, { zero: true })
            }}</span>
            <AppButton
              v-if="group.year && can.viewYears.value"
              :aria-label="t(`${KEY}.holidaysOf`, { code: group.year.code })"
              icon="bi bi-calendar-heart"
              size="small"
              variant="quiet"
              @click="emit('holidays', group.key)"
            >
              {{ counted(`${KEY}.holidayCount`, group.holidays, { zero: true }) }}
            </AppButton>
            <AppButton
              v-if="can.create.value && group.year"
              :aria-label="t(`${KEY}.newIn`, { code: group.year.code })"
              icon="bi bi-plus-lg"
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
          <button
            type="button"
            class="ot-code"
            dir="ltr"
            :aria-label="t(`${KEY}.openTerm`, { name: view.name })"
          >
            {{ view.code }}
          </button>
        </td>
        <td>
          <span class="ot-reg__title">{{ view.name }}</span>
          <span class="ot-reg__under">{{ range(view.start, view.end) }}</span>
        </td>
        <td class="is-days">
          {{ days(view) }}
          <span class="ot-reg__under">{{ teaching(view) }}</span>
        </td>
        <td class="is-exams">
          {{ exams(view) }}
          <span class="ot-reg__under" :class="{ 'ot-lack': !view.examsStart && !view.closed }">
            {{ finals(view) }}
          </span>
        </td>
        <td>
          {{ phase(view) }}
          <span v-if="view.due" class="ot-reg__under ot-lack">{{ t(`${KEY}.due`) }}</span>
          <span v-else class="ot-reg__under">{{ step(view) }}</span>
        </td>
        <td class="is-holds">
          {{ offerings(view) }}
          <span class="ot-reg__under">{{ lectures(view) }}</span>
        </td>
        <td><TermBadge :state="view.state" /></td>
      </tr>
      <tr v-if="!group.rows.length" class="ot-reg__bare">
        <td colspan="7">
          {{ missing(`${KEY}.year.empty`, can.create.value && `${KEY}.year.emptyAdd`) }}
        </td>
      </tr>
    </tbody>
  </table>
</template>

<script setup>
import AppButton from '@/components/common/AppButton.vue'
import { useTerms } from '@/features/semesters/model/composables/useTermRegister'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import TermBadge from '@/features/semesters/ui/components/register/TermBadge.vue'

/**
 * The terms as a table, under their years, the newest first: a row each with
 * its values in words. A year's heading opens the year and has the press for
 * a new term in it; a row pressed opens the term beside the table.
 */
const KEY = 'pages.semestersManagement'

defineProps({
  /** @type {Array<{ key: string, year: any, holidays: number, size: number, rows: any[] }>} */
  groups: { type: Array, required: true },
  openId: { type: String, default: '' },
  yearId: { type: String, default: '' },
})
const emit = defineEmits(['open', 'year', 'holidays', 'create'])

const { can } = useTerms()
const {
  t,
  counted,
  range,
  days,
  teaching,
  exams,
  finals,
  phase,
  step,
  offerings,
  lectures,
  missing,
} = useTermWords()

const headingOf = (group) => group.year?.code ?? t(`${KEY}.year.none`)
const yearLine = (year) =>
  year.is_current ? t(`${KEY}.year.current`) : range(year.starts_on, year.ends_on)
</script>

<style scoped>
.is-code {
  inline-size: 150px;
}

.is-days,
.is-exams,
.is-phase,
.is-holds {
  inline-size: 160px;
}

.is-state {
  inline-size: 110px;
}

/* A year's name opens it: a press that reads as the heading it is. */
.year {
  padding: 0;
  border: 0;
  border-radius: var(--ot-r-xs);
  background: none;
  font: inherit;
  font-weight: 700;
  cursor: pointer;
  text-decoration: underline transparent;
  text-underline-offset: 3px;
  transition: text-decoration-color var(--ot-d-fast) var(--ot-ease);
}

.year:hover,
.year.is-open {
  text-decoration-color: currentColor;
}

.year:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* Narrower: what its details say anyway leaves the table. */
@container register (max-width: 1080px) {
  .is-exams {
    display: none;
  }
}

@container register (max-width: 920px) {
  .is-days,
  .is-holds {
    display: none;
  }
}
</style>
