<template>
  <AppAskDialog
    :advice="advice"
    :blocked="Boolean(blocked)"
    :busy="actions.removing.value"
    :cancel-label="t(`common.actions.${blocked ? 'close' : 'cancel'}`)"
    :code="target?.code ?? ''"
    :confirm-label="t(`${KEY}.${kind}.confirm`)"
    :error="actions.refusal.value"
    :facts="facts"
    :name="kind === 'term' ? (target?.name ?? '') : ''"
    :open="Boolean(target)"
    :text="t(`${KEY}.${kind}.${blocked || 'text'}`)"
    :thing-icon="kind === 'term' ? 'bi bi-calendar3' : 'bi bi-calendar-range'"
    :title="t(`${KEY}.${kind}.${blocked ? 'blockedTitle' : 'title'}`)"
    @cancel="actions.cancel()"
    @confirm="actions.confirm()"
  />
</template>

<script setup>
import { computed } from 'vue'
import AppAskDialog from '@/components/common/AppAskDialog.vue'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'

/**
 * Asked before a term or a year is deleted. A term holding offerings,
 * timetables or lectures is not, nor the current one; a year with terms in
 * it, nor the current year: the dialog says what stands in the way.
 */
const KEY = 'pages.semestersManagement.ask'
const HOLDS = {
  offerings: 'bi bi-journals',
  plans: 'bi bi-calendar3-week',
  lectures: 'bi bi-grid-3x3-gap',
}

const props = defineProps({
  /** What useTermActions returns. */
  actions: { type: Object, required: true },
})

const { t, counted } = useTermWords()

const kind = computed(() => props.actions.asked.value?.kind ?? 'term')
const target = computed(() => props.actions.asked.value?.target ?? null)

/** Why it cannot go, as the key of what to say: the current one, or what it holds. */
const blocked = computed(() => {
  const one = target.value
  if (!one) return ''
  if (kind.value === 'year') return one.is_current ? 'current' : one.semesters_count ? 'holds' : ''
  return one.isCurrent ? 'current' : one.hasContent ? 'holds' : ''
})

const facts = computed(() =>
  blocked.value === 'holds' && kind.value === 'term'
    ? Object.entries(HOLDS).map(([key, icon]) => ({
        icon,
        label: t(`${KEY}.term.${key}`),
        value: target.value[key],
      }))
    : [],
)

const advice = computed(() => {
  if (!blocked.value) return ''
  if (kind.value === 'year' && blocked.value === 'holds') {
    return counted(`${KEY}.year.holdsAdvice`, target.value.semesters_count)
  }
  return t(`${KEY}.${kind.value}.${blocked.value}Advice`)
})
</script>
