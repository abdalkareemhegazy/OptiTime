<template>
  <RegisterHead :answer="answer">
    <template #line>
      <i class="bi bi-calendar3" aria-hidden="true"></i>
      <span>{{ t(`${KEY}.line`) }}</span>
    </template>
    <template #actions>
      <div class="ot-presses">
        <TermsGuide />
        <AppButton v-if="can.createYear.value" icon="bi bi-calendar-plus" @click="emit('year')">
          {{ t(`${KEY}.newYear`) }}
        </AppButton>
        <AppButton
          v-if="can.create.value && store.years.length"
          icon="bi bi-plus-lg"
          variant="primary"
          @click="emit('create')"
        >
          {{ t(`${KEY}.new`) }}
        </AppButton>
      </div>
    </template>

    <RegisterFigures
      v-if="store.initialized && views.length"
      :chosen="shown.state || 'all'"
      :figures="figures"
      :label="t(`${KEY}.figures.label`)"
      @pick="pick('state', $event === 'all' ? '' : $event)"
    />
  </RegisterHead>
</template>

<script setup>
import { computed } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import RegisterFigures from '@/components/register/RegisterFigures.vue'
import RegisterHead from '@/components/register/RegisterHead.vue'
import { useTerms } from '@/features/semesters/model/composables/useTermRegister'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import TermsGuide from '@/features/semesters/ui/components/register/TermsGuide.vue'
import { factLine } from '@/lib/formats'

/**
 * The head of the years and terms: the term every other screen works inside,
 * where it stands and how long is left of it; or what needs doing first, as
 * no current term, two terms on the same days, or a term due its next phase.
 */
const KEY = 'pages.semestersManagement'
const LOOKS = {
  all: { icon: 'bi bi-calendar3' },
  running: { icon: 'bi bi-play-circle', tone: 'var(--ot-success)' },
  upcoming: { icon: 'bi bi-hourglass-top', tone: 'var(--ot-info)' },
  finished: { icon: 'bi bi-check2-circle', tone: 'var(--ot-text-faint)' },
}

const emit = defineEmits(['create', 'year'])
const words = useTermWords()
const { t, counted } = words
const { store, can, views, current, shown, pick, states } = useTerms()

const answer = computed(() => {
  if (!store.initialized) return null
  if (!views.value.length) {
    const key = store.years.length ? 'noTerms' : 'none'
    return { key, tone: 'quiet', icon: 'bi bi-calendar3', ...said(key) }
  }
  const term = current.value
  if (!term)
    return { key: 'noCurrent', tone: 'held', icon: 'bi bi-exclamation-lg', ...said('noCurrent') }
  const overlapping = views.value.filter((view) => view.overlaps.length).length
  if (overlapping) {
    return {
      key: 'overlap',
      tone: 'held',
      icon: 'bi bi-intersect',
      title: counted(`${KEY}.head.overlap`, overlapping),
      text: t(`${KEY}.head.overlapText`),
    }
  }
  if (term.currentEnded) {
    return {
      key: 'ended',
      tone: 'held',
      icon: 'bi bi-flag',
      title: t(`${KEY}.head.ended`, { name: term.name }),
      text: t(`${KEY}.head.endedText`),
    }
  }
  const due = views.value.filter((view) => view.due).length
  if (due) {
    return {
      key: 'due',
      tone: 'held',
      icon: 'bi bi-signpost-split',
      title: counted(`${KEY}.head.due`, due),
      text: t(`${KEY}.head.dueText`),
    }
  }
  return {
    key: 'ready',
    tone: 'ready',
    icon: 'bi bi-check-lg',
    title: t(`${KEY}.head.ready`, { name: term.name }),
    text: factLine([t(`${KEY}.head.readyText`, { phase: words.phase(term) }), words.when(term)]),
  }
})

const said = (key) => ({ title: t(`${KEY}.head.${key}`), text: t(`${KEY}.head.${key}Text`) })

const figures = computed(() =>
  [
    { key: 'all', count: states.value.reduce((sum, { count }) => sum + count, 0) },
    ...states.value,
  ].map(({ key, count }) => ({
    key,
    count,
    ...LOOKS[key],
    label: t(`${KEY}.figures.${key}`),
    note: t(`${KEY}.figures.${key}Note`),
  })),
)
</script>
