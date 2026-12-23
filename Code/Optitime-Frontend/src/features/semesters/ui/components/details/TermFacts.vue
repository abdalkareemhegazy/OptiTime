<template>
  <div class="ot-about">
    <p v-for="note in notes" :key="note.key" class="ot-note" :class="note.look">
      <i :class="note.icon" aria-hidden="true"></i>{{ note.text }}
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
          <bdi v-if="fact.dir" :dir="fact.dir">{{ fact.value }}</bdi>
          <template v-else>{{ fact.value }}</template>
          <span v-if="fact.under" class="ot-facts__under">{{ fact.under }}</span>
          <AppButton
            v-if="fact.part && editable"
            class="ot-facts__press"
            icon="bi bi-calendar-range"
            size="small"
            variant="quiet"
            @click="emit('edit', fact.part)"
          >
            {{ t(`${KEY}.editDays`) }}
          </AppButton>
        </dd>
      </div>
    </dl>

    <section class="ot-about">
      <h3 class="ot-paper__title">
        <i class="bi bi-pencil-square" aria-hidden="true"></i>{{ t(`${KEY}.exams`) }}
      </h3>
      <dl v-if="view.examPeriods.length" class="ot-facts">
        <div
          v-for="(period, index) in view.examPeriods"
          :key="period.id || period.starts_on"
          class="ot-facts__item"
          :style="{ '--i': facts.length + index }"
        >
          <dt>{{ localName(period, locale) }}</dt>
          <dd>
            {{ range(period.starts_on, period.ends_on) }}
            <span class="ot-facts__under">{{ periodLine(period) }}</span>
          </dd>
        </div>
      </dl>
      <p v-else class="ot-note">
        <i class="bi bi-info-circle" aria-hidden="true"></i>{{ t(`${KEY}.noExams`) }}
      </p>
      <AppButton
        v-if="editable"
        class="ot-facts__press"
        icon="bi bi-pencil-square"
        size="small"
        variant="quiet"
        @click="emit('edit', 'exams')"
      >
        {{ t(`${KEY}.editExams`) }}
      </AppButton>
    </section>

    <!-- Rarely done, under what the term is. -->
    <div v-if="mayCurrent || can.delete.value" class="ot-about__more">
      <AppButton
        v-if="mayCurrent"
        icon="bi bi-pin-angle"
        :loading="busy"
        variant="quiet"
        @click="emit('current')"
      >
        {{ t(`${KEY}.makeCurrent`) }}
      </AppButton>
      <AppButton
        v-if="can.delete.value"
        icon="bi bi-trash3"
        variant="danger"
        @click="emit('delete')"
      >
        {{ t(`${KEY}.delete`) }}
      </AppButton>
      <p v-if="mayCurrent" class="ot-about__hint">{{ t(`${KEY}.makeCurrentHint`) }}</p>
    </div>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import { useTerms } from '@/features/semesters/model/composables/useTermRegister'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import { factLine } from '@/lib/formats'
import { localName } from '@/lib/names'
import { isolateCode } from '@/lib/semesters'

/**
 * What a term is: what needs doing about it first, its days and what is
 * taught and examined in them (each changed from where it is read, the file
 * opening on that part), where it stands, and what it holds; under that,
 * making it the current term or deleting it.
 */
const KEY = 'pages.semestersManagement.details'
const M = 'pages.semestersManagement'

const props = defineProps({
  view: { type: Object, required: true },
  /** Being made the current term. */
  busy: { type: Boolean, default: false },
})
const emit = defineEmits(['current', 'delete', 'edit'])

const words = useTermWords()
const { t, locale, counted, range } = words
const { can } = useTerms()

const editable = computed(() => can.update.value && !props.view.closed)
const mayCurrent = computed(() => editable.value && !props.view.isCurrent)

/** What needs saying about it, the most pressing first. */
const notes = computed(() => {
  const { view } = props
  return [
    view.due && {
      key: 'due',
      look: 'is-warning',
      icon: 'bi bi-signpost-split',
      text: words.due(view),
    },
    view.currentEnded && {
      key: 'ended',
      look: 'is-warning',
      icon: 'bi bi-flag',
      text: t(`${M}.notes.currentEnded`),
    },
    view.currentNotStarted && {
      key: 'early',
      look: '',
      icon: 'bi bi-hourglass-top',
      text: t(`${M}.notes.currentNotStarted`),
    },
    view.currentEmpty && {
      key: 'empty',
      look: 'is-seal',
      icon: 'bi bi-journals',
      text: t(`${M}.notes.currentEmpty`),
    },
    view.overlapCodes.length && {
      key: 'overlap',
      look: 'is-danger',
      icon: 'bi bi-intersect',
      text: t(`${M}.notes.overlap`, { codes: view.overlapCodes.map(isolateCode).join(' · ') }),
    },
  ].filter(Boolean)
})

const facts = computed(() => {
  const { view } = props
  const counted0 = (key, count) => counted(`${M}.${key}`, count, { zero: true })
  return [
    {
      label: t(`${KEY}.${locale.value === 'ar' ? 'nameEn' : 'nameAr'}`),
      value: locale.value === 'ar' ? view.nameEn : view.nameAr,
      dir: locale.value === 'ar' ? 'ltr' : 'rtl',
    },
    { label: t(`${KEY}.type`), value: t(`${M}.types.${view.type}`) },
    {
      label: t(`${KEY}.term`),
      value: range(view.start, view.end),
      under: words.days(view),
      part: 'days',
    },
    {
      label: t(`${KEY}.teaching`),
      value: range(view.classesStart, view.classesEnd),
      under: factLine([
        words.teaching(view),
        // The weeks it is counted as, said only when they are not the weeks its days hold.
        view.weeksCount !== words.teachingWeeks(view) &&
          view.weeksCount &&
          counted(`${KEY}.weeksCounted`, view.weeksCount),
        view.lostTeachingDays && counted(`${KEY}.lostDays`, view.lostTeachingDays),
        view.examPauseDays && counted(`${KEY}.pausedDays`, view.examPauseDays),
      ]),
    },
    { label: t(`${KEY}.phase`), value: words.phase(view), under: words.step(view) },
    { label: t(`${KEY}.when`), value: words.when(view) },
    {
      label: t(`${KEY}.offerings`),
      value: counted0('offerings', view.offerings),
      under: view.offerings
        ? counted(`${KEY}.activeOfferings`, view.activeOfferings, { zero: true })
        : '',
    },
    {
      label: t(`${KEY}.plans`),
      value: counted0('plans', view.plans),
      under: view.plans ? counted(`${KEY}.published`, view.publishedPlans, { zero: true }) : '',
    },
    {
      label: t(`${KEY}.lectures`),
      value: counted0('lectures', view.lectures),
      under: view.lectures ? counted(`${KEY}.graded`, view.graded, { zero: true }) : '',
    },
  ]
})

/** How long a period lasts, and whether lectures stop while it does. */
const periodLine = (period) =>
  factLine([counted(`${M}.days`, period.days), period.suspends_classes && t(`${KEY}.pauses`)])
</script>
