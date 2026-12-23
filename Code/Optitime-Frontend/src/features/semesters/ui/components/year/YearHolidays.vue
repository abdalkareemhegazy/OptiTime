<template>
  <div class="ot-about">
    <p class="ot-note">
      <i class="bi bi-info-circle" aria-hidden="true"></i>{{ t(`${KEY}.hint`) }}
    </p>

    <Transition name="ot-fold">
      <HolidayForm v-if="holidays.formOpen && !holidays.draft.id" :holidays="holidays" />
    </Transition>
    <AppButton
      v-if="holidays.editable && !holidays.formOpen"
      class="add"
      icon="bi bi-plus-lg"
      @click="holidays.startNew()"
    >
      {{ t(`${KEY}.add`) }}
    </AppButton>

    <ul v-if="rows.length" class="ot-entries">
      <li v-for="(holiday, index) in rows" :key="holiday.id" :style="{ '--i': index }">
        <Transition name="ot-fold" mode="out-in">
          <HolidayForm
            v-if="holidays.formOpen && holidays.draft.id === holiday.id"
            :holidays="holidays"
          />
          <div v-else class="ot-entry">
            <span class="ot-entry__words">
              <b>{{ localName(holiday, locale) }}</b>
              <small>{{ lineOf(holiday) }}</small>
              <small v-if="holiday.terms.length">
                {{ t(`${KEY}.inTerms`, { terms: listFormat(locale).format(holiday.terms) }) }}
              </small>
            </span>
            <span v-if="holidays.editable" class="ot-presses">
              <AppButton size="small" variant="quiet" @click="holidays.edit(holiday)">
                {{ t(`${KEY}.edit`) }}
              </AppButton>
              <AppButton size="small" variant="danger" @click="holidays.ask(holiday)">
                {{ t(`${KEY}.delete`) }}
              </AppButton>
            </span>
          </div>
        </Transition>
      </li>
    </ul>
    <p v-else-if="!holidays.formOpen" class="ot-note">
      <i class="bi bi-calendar-heart" aria-hidden="true"></i
      >{{ missing(`${KEY}.empty`, holidays.editable && `${KEY}.emptyAdd`) }}
    </p>

    <AppAskDialog
      :busy="holidays.removing"
      :cancel-label="t('common.actions.cancel')"
      :confirm-label="t(`${KEY}.ask.confirm`)"
      :error="holidays.refusal"
      :name="holidays.asked ? localName(holidays.asked, locale) : ''"
      :open="Boolean(holidays.asked)"
      :text="t(`${KEY}.ask.text`)"
      thing-icon="bi bi-calendar-heart"
      :title="t(`${KEY}.ask.title`)"
      @cancel="holidays.cancelAsk()"
      @confirm="holidays.remove()"
    />
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppAskDialog from '@/components/common/AppAskDialog.vue'
import AppButton from '@/components/common/AppButton.vue'
import { useHolidays } from '@/features/semesters/model/composables/useHolidays'
import { useTerms } from '@/features/semesters/model/composables/useTermRegister'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import HolidayForm from '@/features/semesters/ui/components/year/HolidayForm.vue'
import { factLine, listFormat } from '@/lib/formats'
import { localName } from '@/lib/names'

/**
 * A year's holidays, in the order they come: what each stops (lectures,
 * exams, the offices) and the terms whose teaching it takes days from; a new
 * one, or one changed, written in place.
 */
const M = 'pages.semestersManagement'
const KEY = `${M}.holidays`

const props = defineProps({ year: { type: Object, required: true } })

const { t, locale, counted, range, missing } = useTermWords()
const { store, can } = useTerms()
const holidays = useHolidays({
  years: computed(() => store.years),
  semesters: computed(() => store.semesters),
  can,
})
holidays.openFor(props.year.id)

const rows = computed(
  () => holidays.groups.find((group) => group.year?.id === props.year.id)?.holidays ?? [],
)

/** Its days, how many, its kind, and what it stops. */
const lineOf = (holiday) =>
  factLine([
    range(holiday.starts_on, holiday.ends_on),
    counted(`${M}.days`, holiday.days),
    t(`${KEY}.categories.${holiday.category}`),
    ...['classes', 'exams', 'staff']
      .filter((what) => holiday[`affects_${what}`])
      .map((what) => t(`${KEY}.stops.${what}`)),
  ])
</script>

<style scoped>
.add {
  justify-self: start;
}
</style>
