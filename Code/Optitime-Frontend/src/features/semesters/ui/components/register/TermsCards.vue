<template>
  <section v-for="group in groups" :key="group.key">
    <h3 class="ot-cards__head" :style="{ '--tint': group.tint }">
      <span class="ot-reg__dot" aria-hidden="true"></span>
      <span class="ot-reg__heading">{{ group.year?.code ?? t(`${KEY}.year.none`) }}</span>
      <span v-if="group.year?.is_current" class="ot-reg__sub">{{ t(`${KEY}.year.current`) }}</span>
      <span class="ot-reg__tally">{{ counted(`${KEY}.shown`, group.size, { zero: true }) }}</span>
    </h3>
    <ul class="ot-cards__list">
      <li v-for="(view, index) in group.rows" :key="view.id" :style="{ '--i': index }">
        <button
          type="button"
          class="ot-card"
          :class="{ 'is-open': openId === view.id }"
          :data-row="view.id"
          @click="emit('open', view.id)"
        >
          <span class="ot-card__top">
            <span class="ot-card__name">{{ view.name }}</span>
            <span class="ot-code" dir="ltr">{{ view.code }}</span>
          </span>
          <span class="ot-card__facts">
            <span>{{ range(view.start, view.end) }}</span>
            <span>{{ phase(view) }}</span>
            <span>{{ offerings(view) }}</span>
          </span>
          <span class="ot-card__badges">
            <TermBadge :state="view.state" />
            <span v-if="view.due" class="ot-badge is-warning">{{ t(`${KEY}.due`) }}</span>
          </span>
        </button>
      </li>
      <li v-if="group.year && (can.viewYears.value || can.create.value)" class="ot-cards__more">
        <span v-if="!group.rows.length" class="ot-cards__why">{{
          missing(`${KEY}.year.empty`, can.create.value && `${KEY}.year.emptyAdd`)
        }}</span>
        <AppButton
          v-if="can.viewYears.value"
          icon="bi bi-calendar3"
          size="small"
          variant="quiet"
          @click="emit('year', group.key)"
        >
          {{ t(`${KEY}.year.details`) }}
        </AppButton>
        <AppButton
          v-if="can.viewYears.value"
          :aria-label="t(`${KEY}.holidaysOf`, { code: group.year.code })"
          icon="bi bi-calendar-heart"
          size="small"
          variant="quiet"
          @click="emit('holidays', group.key)"
        >
          {{ counted(`${KEY}.holidayCount`, group.holidays, { zero: true }) }}
        </AppButton>
        <AppButton
          v-if="can.create.value"
          :aria-label="t(`${KEY}.newIn`, { code: group.year.code })"
          icon="bi bi-plus-lg"
          size="small"
          @click="emit('create', group.key)"
        >
          {{ t(`${KEY}.new`) }}
        </AppButton>
      </li>
    </ul>
  </section>
</template>

<script setup>
import AppButton from '@/components/common/AppButton.vue'
import { useTerms } from '@/features/semesters/model/composables/useTermRegister'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import TermBadge from '@/features/semesters/ui/components/register/TermBadge.vue'

/** The terms on a phone: a short card each under its year, then the year's own presses. */
const KEY = 'pages.semestersManagement'

defineProps({
  groups: { type: Array, required: true },
  openId: { type: String, default: '' },
  yearId: { type: String, default: '' },
})
const emit = defineEmits(['open', 'year', 'holidays', 'create'])

const { can } = useTerms()
const { t, counted, range, phase, offerings, missing } = useTermWords()
</script>
