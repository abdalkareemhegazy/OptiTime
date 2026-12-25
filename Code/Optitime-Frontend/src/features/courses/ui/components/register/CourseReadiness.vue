<template>
  <section class="check" :class="`is-${tone}`" :aria-labelledby="titleId">
    <header class="check__head">
      <h3 :id="titleId" class="check__title">{{ t(`${KEY}.check`) }}</h3>
      <p class="check__answer">
        <i :class="ANSWER_ICONS[tone]" aria-hidden="true"></i>
        {{ answer }}
      </p>
    </header>

    <ol v-if="!view.archived" class="check__list">
      <li
        v-for="(link, index) in view.chain"
        :key="link.key"
        class="check__item"
        :class="`is-${link.state}`"
        :style="{ '--i': index }"
      >
        <span class="check__mark" aria-hidden="true"><i :class="MARKS[link.state]"></i></span>
        <span class="check__body">
          <span class="check__label">
            {{ t(`${CARD}.${link.state === 'waits' ? 'waiting' : 'links'}.${link.key}`) }}
          </span>
          <span v-for="reason in reasonsOf(link)" :key="reason.key" class="check__why">
            {{ reason.why }}
            <AppButton v-if="reason.fix" size="small" v-bind="reason.fix.press">
              {{ reason.fix.label }}
            </AppButton>
          </span>
        </span>
      </li>
    </ol>

    <!-- Worth knowing, though nothing is left out for it. -->
    <ul v-if="view.warnings.length" class="check__warnings">
      <li v-for="warning in view.warnings" :key="warning.key" class="ot-note is-warning">
        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
        {{ t(`${PAGE}.warnings.${warning.key}`, { count: warning.count ?? 0 }) }}
      </li>
    </ul>

    <!-- Offered or not: said, and changed here when it may be. -->
    <p v-if="view.confirmed" class="ot-note check__note is-seal">
      <i class="bi bi-lock-fill" aria-hidden="true"></i>
      <span>
        {{ t(`${OFFER}.confirmedText`) }}
        <RouterLink v-if="can.offerings.value" class="ot-link" to="/coordinator/offerings">
          {{ t(`${OFFER}.toOfferings`) }}
        </RouterLink>
      </span>
    </p>
    <div v-else-if="view.archived && can.update.value" class="check__offer">
      <AppButton
        icon="bi bi-arrow-counterclockwise"
        :loading="desk.archivingId.value === view.id"
        variant="primary"
        @click="desk.setArchived(view, false)"
      >
        {{ t(`${CARD}.restore`) }}
      </AppButton>
    </div>
    <div v-else-if="canOffer" class="check__offer">
      <AppButton
        :icon="view.offered ? 'bi bi-dash-circle' : 'bi bi-plus-circle'"
        :loading="desk.offering(view.id)"
        :variant="view.offered ? 'ghost' : 'primary'"
        @click="desk.offer(view, !view.offered)"
      >
        {{ t(`${KEY}.${view.offered ? 'withdraw' : 'offer'}`) }}
      </AppButton>
    </div>
  </section>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { useDesk } from '@/features/courses/model/composables/useCourseActions'
import { useRegister } from '@/features/courses/model/composables/useCourseRegister'

/**
 * Will the course reach this term's timetable? The answer first, then what it
 * needs, one line each: met, missing (with why, and the press that mends it),
 * or waiting for the one before. Offering it, or withdrawing it, is here too.
 */
const KEY = 'pages.coursesManagement.register.details'
const CARD = 'pages.coursesManagement.register.card'
const OFFER = 'pages.coursesManagement.register.offer'
const BLOCKERS = 'pages.coursesManagement.blockers'
const PAGE = 'pages.coursesManagement'
const MARKS = { holds: 'bi bi-check-lg', broken: 'bi bi-x-lg', waits: 'bi bi-dash' }
const ANSWER_ICONS = {
  yes: 'bi bi-check-circle-fill',
  no: 'bi bi-x-circle-fill',
  wait: 'bi bi-dash-circle',
  off: 'bi bi-archive',
}
/** Where each reason is mended: the part of the course's file, or its college. */
const MENDS = {
  departmentOff: 'place',
  noSections: 'teaching',
  noTeacher: 'teaching',
  teachersOff: 'teaching',
  noLabRoom: 'teaching',
  tooBig: 'teaching',
  yearOffProgramme: 'card',
  prerequisiteLoop: 'requirements',
}

const props = defineProps({ view: { type: Object, required: true } })
const titleId = `check-${Math.random().toString(36).slice(2, 8)}`

const { t } = useI18n()
const { can, term } = useRegister()
const desk = useDesk()

const tone = computed(() => {
  const { view } = props
  if (view.archived) return 'off'
  if (view.blockers.length) return 'no'
  return view.offered ? 'yes' : 'wait'
})

const answer = computed(
  () =>
    ({
      yes: t(`${KEY}.yes`),
      no: t(`${KEY}.no`),
      wait: t(`${KEY}.notYet`),
      off: t(`${PAGE}.card.archivedHint`),
    })[tone.value],
)

const canOffer = computed(() => can.update.value && Boolean(term.value) && !props.view.archived)

/** Why a line is missing, each reason with the button that mends it for whoever may. */
const reasonsOf = (link) =>
  link.broken.map(({ key, count = 0 }) => ({
    key,
    why: t(`${BLOCKERS}.${key}`, { count }),
    fix: fixFor(MENDS[key]),
  }))

function fixFor(mend) {
  const away = mend === 'place'
  if (away ? !can.places.value : !can.update.value) return null
  return {
    label: t(`${CARD}.fix.${mend}`),
    press: away
      ? { tag: 'RouterLink', to: '/admin/organization' }
      : { onClick: () => desk.edit(props.view, mend) },
  }
}
</script>

<style scoped>
.check {
  --tone: var(--ot-success);

  display: grid;
  gap: var(--ot-s-4);
  padding: var(--ot-s-4) var(--ot-s-5);
  border: 1px solid color-mix(in srgb, var(--tone) 30%, transparent);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--tone) 5%, var(--ot-surface));
}

.check.is-no {
  --tone: var(--ot-danger);
}

.check.is-wait,
.check.is-off {
  --tone: var(--ot-text-faint);
}

.check__head {
  display: grid;
  gap: var(--ot-s-1);
}

.check__title {
  margin: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.check__answer {
  display: flex;
  align-items: center;
  gap: var(--ot-s-2);
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: var(--tone);
  animation: ot-settle var(--ot-d-slow) var(--ot-ease-out) both;
}

/* ---- What it needs, a line each ---- */

.check__list {
  display: grid;
  gap: var(--ot-s-2);
  margin: 0;
  padding: 0;
  list-style: none;
}

.check__item {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  align-items: start;
  gap: var(--ot-s-3);
  animation: ot-settle var(--ot-d-slow) var(--ot-ease-out) both;
  animation-delay: calc(var(--ot-d-fast) + var(--i) * var(--ot-stagger));
}

.check__mark {
  display: grid;
  place-items: center;
  inline-size: var(--ot-s-6);
  block-size: var(--ot-s-6);
  border-radius: 50%;
  font-size: var(--ot-t-xs);
}

.is-holds .check__mark {
  background: var(--ot-success-wash);
  color: var(--ot-success);
}

.is-broken .check__mark {
  background: var(--ot-danger);
  color: var(--ot-surface);
}

.is-waits .check__mark {
  border: 1px dashed var(--ot-border-strong);
  color: var(--ot-text-faint);
}

.check__body {
  display: grid;
  gap: var(--ot-s-1);
  padding-block-start: var(--ot-s-half);
}

.check__label {
  font-weight: 600;
  color: var(--ot-text);
}

.is-waits .check__label {
  font-weight: 400;
  color: var(--ot-text-faint);
}

.check__why {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-2) var(--ot-s-3);
  font-size: var(--ot-t-sm);
  color: var(--ot-danger);
}

.check__note {
  margin: 0;
}

.check__warnings {
  display: grid;
  gap: var(--ot-s-2);
  margin: 0;
  padding: 0;
  list-style: none;
}

.check__offer {
  display: flex;
}

@media (prefers-reduced-motion: reduce) {
  .check__answer,
  .check__item {
    animation: none;
  }
}
</style>
