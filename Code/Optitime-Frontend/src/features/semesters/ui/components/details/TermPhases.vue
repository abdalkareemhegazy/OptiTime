<template>
  <div class="ot-about">
    <ol class="ladder" :aria-label="t(`${KEY}.trackLabel`, { phase: phaseName(status, sitting) })">
      <li
        v-for="(step, position) in SEMESTER_STATUSES"
        :key="step"
        class="ladder__step"
        :class="{
          'is-done': position < at,
          'is-here': position === at,
          'is-due': step === view.due,
        }"
        :style="{ '--i': position }"
        :aria-current="position === at ? 'step' : undefined"
      >
        <span class="ladder__mark" aria-hidden="true">
          <i v-if="position < at" class="bi bi-check-lg"></i>
          <template v-else>{{ number(position + 1) }}</template>
        </span>
        <span class="ladder__words">
          <b>{{ t(`${KEY}.status.${step}`) }}</b>
          <small v-if="position === at && sitting" class="ladder__sat">
            {{ factLine([localName(sitting, locale), range(sitting.starts_on, sitting.ends_on)]) }}
          </small>
          <small v-else-if="position === at || step === view.due">{{
            t(`${KEY}.about.${step}`)
          }}</small>
        </span>
      </li>
    </ol>

    <RegisterWait v-if="phases.loading && !phases.workflow" :rows="3" />
    <p v-else-if="phases.loadFailed && !phases.workflow" class="ot-note is-danger">
      <i class="bi bi-wifi-off" aria-hidden="true"></i>{{ t(`${KEY}.loadFailed`) }}
      <AppButton size="small" variant="quiet" @click="phases.reload()">{{
        t(`${KEY}.retry`)
      }}</AppButton>
    </p>

    <section v-else-if="phases.move" class="ot-about">
      <h3 class="ot-paper__title">
        <i class="bi bi-signpost-split" aria-hidden="true"></i>{{ t(`${KEY}.movesTitle`) }}
      </h3>
      <AppSegments
        v-if="phases.moves.length > 1"
        :label="t(`${KEY}.movesTitle`)"
        :model-value="phases.selected"
        :options="moveOptions"
        @update:model-value="phases.choose"
      />

      <ul v-if="phases.move.checks.length" class="ot-entries">
        <li
          v-for="(check, index) in phases.move.checks"
          :key="check.key"
          class="checks__item"
          :class="lookOf(check)"
          :style="{ '--i': index }"
        >
          <i :class="iconOf(check)" aria-hidden="true"></i>
          <span>
            <b>{{ t(`${KEY}.checks.${check.key}.title`) }}</b>
            <small>{{ checkLine(check) }}</small>
          </span>
          <span class="checks__level">{{ t(`${KEY}.level.${check.level}`) }}</span>
        </li>
      </ul>
      <p v-else class="ot-note is-success">
        <i class="bi bi-check2-circle" aria-hidden="true"></i>{{ t(`${KEY}.noChecks`) }}
      </p>

      <template v-if="can.transition.value">
        <p v-if="phases.move.direction === 'back'" class="ot-note">
          <i class="bi bi-arrow-return-left" aria-hidden="true"></i>{{ t(`${KEY}.backNote`) }}
        </p>
        <p v-else-if="phases.move.returning" class="ot-note">
          <i class="bi bi-arrow-repeat" aria-hidden="true"></i>{{ t(`${KEY}.returnNote`) }}
        </p>
        <AppTextField
          v-if="phases.move.needsReason"
          :error="phases.attempted && phases.reasonMissing ? t(`${KEY}.reasonRequired`) : ''"
          :label="t(`${KEY}.reason`)"
          :model-value="phases.comment"
          :placeholder="t(`${KEY}.reasonPlaceholder`)"
          :rows="2"
          @update:model-value="phases.setComment"
        />
        <p v-if="phases.failingBlocking.length" class="ot-note is-danger">
          <i class="bi bi-x-octagon" aria-hidden="true"></i>{{ t(`${KEY}.blockedHint`) }}
        </p>
        <p v-else-if="phases.failingWarnings.length" class="ot-note is-warning">
          <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
          {{ counted(`${KEY}.warningsHint`, phases.failingWarnings.length) }}
        </p>
        <p v-if="phases.error" class="ot-note is-danger" role="alert">
          <i class="bi bi-exclamation-octagon" aria-hidden="true"></i>{{ phases.error }}
        </p>
        <AppButton
          class="go"
          :disabled="!phases.canConfirm"
          :icon="
            phases.move.direction === 'back' ? 'bi bi-arrow-return-left' : 'bi bi-arrow-left-circle'
          "
          :loading="phases.submitting"
          :variant="phases.move.direction === 'back' ? 'danger' : 'primary'"
          @click="phases.confirm()"
        >
          {{ t(`${KEY}.confirm.${wayOf(phases.move)}`, { phase: moveName(phases.move) }) }}
        </AppButton>
      </template>
      <p v-else class="ot-note">
        <i class="bi bi-eye" aria-hidden="true"></i>{{ t(`${KEY}.viewOnly`) }}
      </p>
    </section>

    <section v-if="history.length" class="ot-about">
      <h3 class="ot-paper__title">
        <i class="bi bi-clock-history" aria-hidden="true"></i>{{ t(`${KEY}.historyTitle`) }}
      </h3>
      <ol class="ot-entries">
        <li
          v-for="(entry, index) in history"
          :key="entry.id || index"
          class="moved"
          :style="{ '--i': index }"
        >
          <b>{{ historyLine(entry) }}</b>
          <small>{{ whoWhen(entry) }}</small>
          <q v-if="entry.comment">{{ entry.comment }}</q>
          <small v-if="entry.warnings.length" class="is-warned">
            {{ t(`${KEY}.movedDespite`, { list: checkList(entry.warnings) }) }}
          </small>
        </li>
      </ol>
    </section>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount } from 'vue'
import AppButton from '@/components/common/AppButton.vue'
import AppSegments from '@/components/common/AppSegments.vue'
import AppTextField from '@/components/common/AppTextField.vue'
import RegisterWait from '@/components/register/RegisterWait.vue'
import { useSemesterPhases } from '@/features/semesters/model/composables/useSemesterPhases'
import { useTerms } from '@/features/semesters/model/composables/useTermRegister'
import { useTermWords } from '@/features/semesters/model/composables/useTermWords'
import { dateTime, factLine, listFormat, number, sayDate } from '@/lib/formats'
import { localName } from '@/lib/names'
import { SEMESTER_STATUSES, statusIndex } from '@/lib/semesters'

/**
 * A term's seven phases, from planning to closed: where it stands, the moves
 * open from there with every condition checked as it is now, the move made
 * here with the reason a move back needs, and every move made so far.
 */
const KEY = 'pages.semestersManagement.phases'
const ORIGINS = {
  'semesters.create': 'created',
  'semesters.seeded': 'seeded',
  'semesters.phases_introduced': 'introduced',
}

const props = defineProps({ view: { type: Object, required: true } })

const { t, locale, counted, range, phaseName } = useTermWords()
const { can } = useTerms()
const phases = useSemesterPhases({ canTransition: can.transition })
phases.openFor(props.view)
onBeforeUnmount(() => phases.close())

const status = computed(() => phases.workflow?.status ?? props.view.status)
const at = computed(() => Math.max(0, statusIndex(status.value)))
const history = computed(() => phases.workflow?.history ?? [])
/** The exam period it is sitting, as the term's periods name it now. */
const sitting = computed(() =>
  status.value === 'exams'
    ? (props.view.examPeriods.find((period) => period.id === phases.workflow?.examPeriodId) ?? null)
    : null,
)

/** Forward, back, or back where it was as the way on. */
const wayOf = (move) => (move.returning ? 'returning' : move.direction)
/** Where a move goes: the exam period it goes into, or the phase. */
const moveName = (move) => phaseName(move.to, move.examPeriod)

const moveOptions = computed(() =>
  phases.moves.map((move) => ({
    value: move.key,
    label: t(`${KEY}.move.${wayOf(move)}`, { phase: moveName(move) }),
  })),
)

const lookOf = (check) =>
  check.passed ? 'is-passed' : check.level === 'blocking' ? 'is-blocking' : 'is-warning'
const iconOf = (check) =>
  check.passed
    ? 'bi bi-check-circle'
    : check.level === 'blocking'
      ? 'bi bi-x-circle'
      : 'bi bi-exclamation-circle'

/** A check's one line, in the words its result calls for. */
const checkLine = (check) =>
  t(`${KEY}.checks.${check.key}.${check.passed ? 'passed' : 'failed'}`, {
    count: number(check.count ?? 0),
    date: sayDate(check.date, locale.value, { weekday: false }),
  })

const checkList = (keys) =>
  listFormat(locale.value).format(keys.map((key) => t(`${KEY}.checks.${key}.title`)))

function historyLine(entry) {
  if (!entry.from) {
    return t(`${KEY}.origin.${ORIGINS[entry.action] ?? 'created'}`, {
      phase: t(`${KEY}.status.${entry.to}`),
    })
  }
  // The exams phase by the period that was sat, going in or coming out.
  const way = entry.returning ? 'returning' : entry.direction === 'back' ? 'back' : 'forward'
  return t(`${KEY}.moved.${way}`, {
    from: phaseName(entry.from, entry.from === 'exams' ? entry.examPeriod : null),
    to: phaseName(entry.to, entry.to === 'exams' ? entry.examPeriod : null),
  })
}

const whoWhen = (entry) =>
  factLine([
    entry.actor ? localName(entry.actor, locale.value) : t(`${KEY}.bySystem`),
    dateTime(entry.at),
  ])
</script>

<style scoped>
/* The seven phases down the panel: those passed checked, the one it is in marked, the rest waiting. */
.ladder {
  display: grid;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ladder__step {
  position: relative;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr);
  gap: var(--ot-s-3);
  padding-block: var(--ot-s-2);
  color: var(--ot-text-faint);
  animation: ot-settle var(--ot-d-slow) var(--ot-ease-out) both;
  animation-delay: calc(var(--i) * 30ms);
}

/* The line down to the next phase, through the marks. */
.ladder__step:not(:last-child)::before {
  content: '';
  position: absolute;
  inset-block: calc(var(--ot-s-2) + var(--ot-s-6)) calc(var(--ot-s-2) * -1);
  inset-inline-start: calc(var(--ot-s-6) / 2 - 1px);
  inline-size: 2px;
  background: var(--ot-border);
}

.ladder__step.is-done:not(:last-child)::before {
  background: var(--ot-brand-500);
}

.ladder__mark {
  display: grid;
  place-items: center;
  inline-size: var(--ot-s-6);
  block-size: var(--ot-s-6);
  border: 2px solid var(--ot-border);
  border-radius: 50%;
  background: var(--ot-surface);
  font-size: var(--ot-t-xs);
  font-weight: 700;
}

.is-done .ladder__mark {
  border-color: var(--ot-brand-500);
  background: var(--ot-brand-500);
  color: var(--ot-surface);
}

.is-here .ladder__mark {
  border-color: var(--ot-brand-500);
  color: var(--ot-brand-600);
  box-shadow: 0 0 0 4px var(--ot-brand-50);
}

.is-due .ladder__mark {
  border-color: var(--ot-warning);
  color: var(--ot-warning);
}

.ladder__words {
  display: grid;
  align-content: center;
  gap: var(--ot-s-half);
  min-block-size: var(--ot-s-6);
}

.is-done .ladder__words,
.is-here .ladder__words {
  color: var(--ot-text);
}

.ladder__words small,
.checks__item small {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

/* The period it is sitting, said in the phase's own colour. */
.ladder__words .ladder__sat {
  color: var(--ot-brand-600);
  font-weight: 600;
}

/* The conditions of a move, each with how it stands now. */
.checks__item {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: start;
  gap: var(--ot-s-3);
}

.checks__item > span,
.moved {
  display: grid;
  gap: var(--ot-s-half);
}

.checks__item.is-passed > i {
  color: var(--ot-success);
}

.checks__item.is-blocking > i {
  color: var(--ot-danger);
}

.checks__item.is-warning > i {
  color: var(--ot-warning);
}

.checks__level {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.go {
  justify-self: start;
}

/* Every move made, the newest first: what it was, who made it and when, and why. */
.moved small {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.moved q {
  color: var(--ot-text-muted);
}

.moved .is-warned {
  color: var(--ot-warning);
}
</style>
