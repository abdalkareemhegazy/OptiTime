<template>
  <div class="ot-about">
    <p v-if="year.is_current" class="ot-note is-seal">
      <i class="bi bi-pin-angle" aria-hidden="true"></i>{{ t(`${M}.yearEditor.isCurrentText`) }}
    </p>

    <dl class="ot-facts">
      <div
        v-for="(fact, index) in facts"
        :key="fact.label"
        class="ot-facts__item"
        :style="{ '--i': index }"
      >
        <dt>{{ fact.label }}</dt>
        <dd>
          {{ fact.value }}
          <span v-if="fact.under" class="ot-facts__under">{{ fact.under }}</span>
        </dd>
      </div>
    </dl>

    <section class="ot-about">
      <h3 class="ot-paper__title">
        <i class="bi bi-calendar3" aria-hidden="true"></i>{{ t(`${KEY}.terms`) }}
      </h3>
      <ul v-if="terms.length" class="ot-cards__list terms">
        <li v-for="(view, index) in terms" :key="view.id" :style="{ '--i': index }">
          <button type="button" class="ot-card" @click="openTerm(view.id)">
            <span class="ot-card__top">
              <span class="ot-card__name">{{ view.name }}</span>
              <span class="ot-code" dir="ltr">{{ view.code }}</span>
            </span>
            <span class="ot-card__facts">
              <span>{{ range(view.start, view.end) }}</span>
              <span>{{ phase(view) }}</span>
            </span>
            <span class="ot-card__badges"><TermBadge :state="view.state" /></span>
          </button>
        </li>
      </ul>
      <p v-else class="ot-note">
        <i class="bi bi-info-circle" aria-hidden="true"></i
        >{{ missing(`${M}.year.empty`, can.create.value && `${M}.year.emptyAdd`) }}
      </p>
    </section>

    <!-- Rarely done, under what the year is. -->
    <div v-if="mayCurrent || can.deleteYear.value" class="ot-about__more">
      <AppButton
        v-if="mayCurrent"
        icon="bi bi-pin-angle"
        :loading="busy"
        variant="quiet"
        @click="emit('current')"
      >
        {{ t(`${M}.yearEditor.makeCurrent`) }}
      </AppButton>
      <AppButton
        v-if="can.deleteYear.value"
        icon="bi bi-trash3"
        variant="danger"
        @click="emit('delete')"
      >
        {{ t(`${M}.yearEditor.delete`) }}
      </AppButton>
      <p v-if="mayCurrent" class="ot-about__hint">{{ t(`${KEY}.makeCurrentHint`) }}</p>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import { holidaysIn } from '@/features/semesters/lib/termView'
import { useTerms } from '@/features/semesters/model/composables/useTermRegister'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import TermBadge from '@/features/semesters/ui/components/register/TermBadge.vue'
import { daysFromTo } from '@/lib/clock'

/** What a year is: its days, its terms (each opening beside the table), and its holidays; under that, making it current or deleting it. */
const M = 'pages.semestersManagement'
const KEY = `${M}.yearDetails`

const props = defineProps({
  year: { type: Object, required: true },
  busy: { type: Boolean, default: false },
})
const emit = defineEmits(['current', 'delete'])

const { t, counted, range, phase, missing } = useTermWords()
const { store, can, views, openTerm } = useTerms()

const mayCurrent = computed(() => can.updateYear.value && !props.year.is_current)
const terms = computed(() =>
  views.value
    .filter((view) => view.yearId === props.year.id)
    .sort((a, b) => a.start.localeCompare(b.start)),
)

const facts = computed(() => {
  const { year } = props
  return [
    {
      label: t(`${KEY}.days`),
      value: range(year.starts_on, year.ends_on),
      under: counted(`${M}.days`, daysFromTo(year.starts_on, year.ends_on)),
    },
    {
      label: t(`${KEY}.terms`),
      value: counted(`${M}.shown`, year.semesters_count, { zero: true }),
    },
    {
      label: t(`${KEY}.holidays`),
      value: counted(`${M}.holidayCount`, holidaysIn(year, store.holidays).length, { zero: true }),
    },
  ]
})
</script>

<style scoped>
.terms {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  overflow: clip;
}
</style>
