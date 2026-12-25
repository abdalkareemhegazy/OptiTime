<template>
  <RegisterHead :answer="answer">
    <template #line>
      <i class="bi bi-calendar-range" aria-hidden="true"></i>
      <template v-if="term">
        <b>{{ localName(term, locale) }}</b>
        <span class="ot-badge is-brand">
          {{ t(`${KEY}.phase`, { phase: t(`${PHASES}.${term.status}`) }) }}
        </span>
      </template>
      <RouterLink v-else-if="loaded" class="ot-link" to="/admin/semesters">
        {{ t(`${KEY}.toTerms`) }}
      </RouterLink>
      <span v-else class="ot-skeleton" :style="{ '--w': '220px' }"></span>
    </template>
    <template #actions>
      <div class="ot-presses">
        <CoursesGuide />
        <AppButton
          v-if="can.create.value"
          icon="bi bi-plus-lg"
          variant="primary"
          @click="emit('create')"
        >
          {{ t('pages.coursesManagement.actions.newCourse') }}
        </AppButton>
      </div>
    </template>

    <template v-if="loaded && views.length">
      <RegisterFigures
        :chosen="shown.state || 'all'"
        :figures="figures"
        :label="t(`${PAGE}.figures.label`)"
        @pick="pickState"
      />
      <RegisterReasons
        :chosen="shown.reason"
        :reasons="said"
        :title="t(`${PAGE}.reasons.title`)"
        @pick="pick('reason', $event)"
      />
    </template>
  </RegisterHead>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import RegisterFigures from '@/components/register/RegisterFigures.vue'
import RegisterHead from '@/components/register/RegisterHead.vue'
import RegisterReasons from '@/components/register/RegisterReasons.vue'
import { useRegister } from '@/features/courses/model/composables/useCourseRegister'
import CoursesGuide from '@/features/courses/ui/components/register/CoursesGuide.vue'
import { localName } from '@/lib/names'
import { useCounted } from '@/lib/useCounted'

/**
 * The head of the register: the term it offers for, the answer the page is
 * opened for (will the timetable take every course offered?), the figures of
 * where the courses stand, and what holds any back.
 */
const PAGE = 'pages.coursesManagement.register'
const KEY = `${PAGE}.head`
const PHASES = 'pages.semestersManagement.phases.status'
const LOOKS = {
  all: { icon: 'bi bi-journals' },
  ready: { icon: 'bi bi-check2-circle', tone: 'var(--ot-success)' },
  blocked: { icon: 'bi bi-exclamation-octagon', tone: 'var(--ot-danger)' },
  notOffered: { icon: 'bi bi-dash-circle', tone: 'var(--ot-text-faint)' },
  archived: { icon: 'bi bi-archive', tone: 'var(--ot-border-strong)' },
}

const emit = defineEmits(['create'])
const { t, locale } = useI18n()
const counted = useCounted()
const { store, can, term, views, shown, pick, states, reasons, heldBack, offeredCount } =
  useRegister()

const loaded = computed(() => store.initialized)

const answer = computed(() => {
  if (!loaded.value) return null
  if (!term.value) return { tone: 'quiet', icon: 'bi bi-calendar-x', ...words('noTerm') }
  if (heldBack.value) {
    return {
      key: 'held',
      tone: 'held',
      icon: 'bi bi-exclamation-lg',
      title: counted(`${KEY}.heldBack`, heldBack.value),
      text: t(`${KEY}.heldBackText`),
    }
  }
  if (!offeredCount.value) {
    return { tone: 'quiet', icon: 'bi bi-journal-plus', ...words('noneOffered') }
  }
  return { tone: 'ready', icon: 'bi bi-check-lg', ...words('allReady') }
})

function words(key) {
  return { key, title: t(`${KEY}.${key}`), text: t(`${KEY}.${key}Text`) }
}

const figures = computed(() => {
  const inUse = states.value
    .filter(({ key }) => key !== 'archived')
    .reduce((sum, { count }) => sum + count, 0)
  return [
    { key: 'all', count: inUse, label: t(`${PAGE}.figures.all`) },
    ...states.value.map(({ key, count }) => ({
      key,
      count,
      label: t(`${PAGE}.states.${key}`),
      loud: key === 'blocked' && count > 0,
    })),
  ].map((figure) => ({
    ...figure,
    ...LOOKS[figure.key],
    note: t(`${PAGE}.figures.${figure.key}Note`),
  }))
})

/** "All" is no state in particular; a state pressed again goes back to it. */
function pickState(key) {
  if (key === 'all') shown.state = ''
  else pick('state', key)
  if (shown.state !== 'blocked') shown.reason = ''
}

const said = computed(() =>
  reasons.value.map((reason) => ({ ...reason, label: t(`${PAGE}.reasons.${reason.key}`) })),
)
</script>
