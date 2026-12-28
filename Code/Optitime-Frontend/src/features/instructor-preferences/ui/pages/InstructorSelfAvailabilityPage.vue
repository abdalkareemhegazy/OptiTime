<template>
  <div class="sa">
    <!-- Hero -->
    <header class="sh">
      <div class="sh__cover" aria-hidden="true">
        <span class="sh__orb sh__orb--a"></span>
        <span class="sh__orb sh__orb--b"></span>
        <span class="sh__grid"></span>
      </div>

      <div class="sh__body">
        <!-- Three days standing on a tilted plane -->
        <div class="sh__rig" aria-hidden="true">
          <div class="sh__rig-inner">
            <span class="sh__card sh__card--a"></span>
            <span class="sh__card sh__card--b"></span>
            <span class="sh__card sh__card--c"></span>
          </div>
        </div>

        <div class="sh__text">
          <h1 class="sh__title">{{ t(`${KEY}.title`) }}</h1>
          <p class="sh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
        </div>
      </div>

      <dl v-if="view && !loadError" class="sh__stats">
        <div
          v-for="(stat, index) in statCells"
          :key="stat.key"
          class="stat"
          :style="{ '--s': index }"
        >
          <dt class="stat__label">
            <i :class="stat.icon" aria-hidden="true"></i>
            {{ stat.label }}
          </dt>
          <dd class="stat__value" :class="stat.tone ? `stat__value--${stat.tone}` : ''">
            <AppCountUp
              v-if="Number.isInteger(stat.value)"
              :delay="index * 80"
              :value="stat.value"
            />
            <span v-else>{{ number(stat.value, 1) }}</span>
            <small v-if="stat.note">{{ stat.note }}</small>
          </dd>
        </div>
      </dl>
    </header>

    <!-- Which term -->
    <TermPicker
      v-if="view && terms.length"
      :current="term?.id ?? ''"
      :disabled="Boolean(saving) || loading"
      :terms="terms"
      @pick="switchTerm"
    />

    <transition name="swap" mode="out-in">
      <section v-if="!can.view.value" key="forbidden" class="sempty">
        <span class="sempty__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
        <h2 class="sempty__title">{{ t(`${KEY}.empty.forbiddenTitle`) }}</h2>
        <p class="sempty__text">{{ t(`${KEY}.empty.forbiddenText`) }}</p>
      </section>

      <div v-else-if="loading && !view" key="loading" class="skel-stack" aria-busy="true">
        <div v-for="n in 3" :key="n" class="skel" :style="{ '--i': n }"></div>
      </div>

      <section v-else-if="loadError" key="error" class="sempty">
        <span class="sempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
        <h2 class="sempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
        <p class="sempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
        <AppButton icon="bi bi-arrow-clockwise" @click="retry">
          {{ t(`${KEY}.actions.retry`) }}
        </AppButton>
      </section>

      <section v-else-if="!term" key="noterm" class="sempty">
        <span class="sempty__icon"><i class="bi bi-calendar-x" aria-hidden="true"></i></span>
        <h2 class="sempty__title">{{ t(`${KEY}.empty.noTermTitle`) }}</h2>
        <p class="sempty__text">{{ t(`${KEY}.empty.noTermText`) }}</p>
      </section>

      <section v-else-if="!grid.days.length || !grid.slots.length" key="noweek" class="sempty">
        <span class="sempty__icon"><i class="bi bi-calendar-x" aria-hidden="true"></i></span>
        <h2 class="sempty__title">{{ t(`${KEY}.empty.noWeekTitle`) }}</h2>
        <p class="sempty__text">{{ t(`${KEY}.empty.noWeekText`) }}</p>
      </section>

      <div v-else :key="`week-${term.id}`" class="sa__body" :class="{ 'is-busy': loading }">
        <EntryNotice
          :status="status"
          :submitted-at="view.submitted_at ?? ''"
          :term="term"
          :updated-at="view.updated_at ?? ''"
          @go="switchTerm"
        />

        <!-- A week given for another term, to start from -->
        <div v-if="startFrom.length" class="start">
          <i class="bi bi-clock-history start__icon" aria-hidden="true"></i>
          <span class="start__text">{{ t(`${KEY}.start.text`) }}</span>
          <button
            v-for="item in startFrom"
            :key="item.id"
            type="button"
            class="start__btn"
            @click="copyFrom(item.id)"
          >
            <i class="bi bi-files" aria-hidden="true"></i>
            {{ t(`${KEY}.start.from`, { term: localName(item) }) }}
          </button>
        </div>

        <div class="panel">
          <header class="panel__head">
            <div>
              <h2 class="panel__title">{{ t(`${KEY}.sections.weekTitle`) }}</h2>
              <p class="panel__hint">
                {{ editable ? t(`${KEY}.sections.weekHint`) : t(`${KEY}.sections.weekHintRead`) }}
              </p>
            </div>
            <span class="verdict" :class="`verdict--${verdict}`">
              <i :class="VERDICT_ICONS[verdict]" aria-hidden="true"></i>
              {{ verdictText }}
            </span>
          </header>

          <BrushBar
            v-if="editable"
            v-model:brush="brush"
            v-model:reason="reason"
            :disabled="Boolean(saving)"
            :reasons="REASONS"
            @clear="clearAll"
            @close-rest="closeTheRest"
          />

          <!-- Anything that stops it being saved, each said plainly; advice only while it can be changed -->
          <ul v-if="editable && (problems.length || notices.length || dropped)" class="issues">
            <li v-for="problem in problems" :key="problem.code" class="issue issue--block">
              <i class="bi bi-x-octagon-fill" aria-hidden="true"></i>
              {{ t(`${KEY}.issues.${problem.code}`, problem.values ?? {}) }}
            </li>
            <li v-if="dropped" class="issue">
              <i class="bi bi-scissors" aria-hidden="true"></i>
              {{ t(`${KEY}.warnings.dropped`, { count: dropped }) }}
            </li>
            <li v-for="notice in notices" :key="notice.code" class="issue">
              <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
              {{ t(`${KEY}.warnings.${notice.code}`, formatValues(notice.values)) }}
            </li>
          </ul>

          <p v-if="serverError" class="issue issue--server" role="alert">
            <i class="bi bi-x-octagon-fill" aria-hidden="true"></i>
            {{ serverError }}
          </p>

          <AvailabilityGrid
            :day-labels="dayLabels"
            :days="grid.days"
            :disabled="!editable || Boolean(saving)"
            :reason-labels="reasonLabels"
            :reason-of="reasonOf"
            :refused="refused"
            :slots="grid.slots"
            :state-of="stepState"
            @day="setDay"
            @press="press"
            @stroke-end="endStroke"
            @stroke-enter="extendStroke"
            @stroke-start="startStroke"
          />
        </div>

        <div class="panel panel--pair">
          <ClosedTimes
            :blocks="blocks"
            :day-labels="dayLabels"
            :disabled="Boolean(saving)"
            :readonly="!editable"
            :reasons="REASONS"
            @reason="setReason"
          />

          <label class="notes">
            <span class="notes__title">{{ t(`${KEY}.notes.title`) }}</span>
            <span class="notes__hint">{{ t(`${KEY}.notes.hint`) }}</span>
            <textarea
              v-model="notes"
              class="notes__field"
              :disabled="!editable || Boolean(saving)"
              :maxlength="LIMITS.notes"
              :placeholder="t(`${KEY}.notes.placeholder`)"
              rows="4"
            ></textarea>
            <small class="notes__count">{{ notes.length }} / {{ LIMITS.notes }}</small>
          </label>
        </div>
      </div>
    </transition>
  </div>

  <!-- Unsaved, or not yet handed in -->
  <transition name="bar">
    <div v-if="showBar" class="savebar">
      <span class="savebar__text">
        <strong>{{ barTitle }}</strong>
        <span>{{ barText }}</span>
      </span>
      <div class="savebar__actions">
        <AppButton v-if="dirty" :disabled="Boolean(saving)" variant="quiet" @click="reset">
          {{ t(`${KEY}.actions.reset`) }}
        </AppButton>
        <AppButton
          v-if="dirty"
          icon="bi bi-save"
          :loading="saving === 'draft'"
          :disabled="Boolean(saving) || problems.length > 0"
          :variant="submittable ? 'ghost' : 'primary'"
          @click="save(false)"
        >
          {{ submittable ? t(`${KEY}.actions.saveDraft`) : t(`${KEY}.actions.save`) }}
        </AppButton>
        <AppButton
          v-if="submittable"
          icon="bi bi-send-check"
          :loading="saving === 'submit'"
          :disabled="Boolean(saving) || problems.length > 0"
          variant="primary"
          @click="save(true)"
        >
          {{ view?.submitted_at ? t(`${KEY}.actions.submitAgain`) : t(`${KEY}.actions.submit`) }}
        </AppButton>
      </div>
    </div>
  </transition>
</template>

<script setup>
/**
 * "When I am free": a teacher's week for a term (Phase 6, step 2). Which term,
 * whether it takes availability now, where the teacher's own week stands;
 * the week painted step by step — preferred, open, closed — with why the
 * closed times are closed and a word for the coordinator; saved as a draft
 * and handed in.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import { countKey } from '@/lib/countKey'
import { DAYS, KEY, LIMITS, REASONS } from '@/features/instructor-preferences/lib/availability'
import { useInstructorAvailabilityPage } from '@/features/instructor-preferences/model/composables/useInstructorAvailabilityPage'
import AvailabilityGrid from '@/features/instructor-preferences/ui/components/AvailabilityGrid.vue'
import BrushBar from '@/features/instructor-preferences/ui/components/BrushBar.vue'
import ClosedTimes from '@/features/instructor-preferences/ui/components/ClosedTimes.vue'
import EntryNotice from '@/features/instructor-preferences/ui/components/EntryNotice.vue'
import TermPicker from '@/features/instructor-preferences/ui/components/TermPicker.vue'
import { number } from '@/lib/formats'
import { localName } from '@/lib/names'

const VERDICT_ICONS = {
  within: 'bi bi-check2-circle',
  tight: 'bi bi-thermometer-half',
  short: 'bi bi-exclamation-triangle-fill',
  free: 'bi bi-calendar2-check',
}

const { t } = useI18n()

const {
  can,
  loading,
  loadError,
  saving,
  serverError,
  refused,
  view,
  term,
  terms,
  history,
  status,
  editable,
  submittable,
  grid,
  draft,
  notes,
  brush,
  reason,
  summary,
  problems,
  notices,
  blocks,
  dirty,
  dropped,
  stepState,
  reasonOf,
  startStroke,
  extendStroke,
  endStroke,
  press,
  setDay,
  closeTheRest,
  clearAll,
  setReason,
  copyFrom,
  switchTerm,
  reset,
  save,
  retry,
} = useInstructorAvailabilityPage()

/** Day names come from the shared block, so every screen spells them alike. */
const dayLabels = computed(() =>
  Object.fromEntries(DAYS.map((day) => [day, t(`common.days.${day}`)])),
)

const reasonLabels = computed(() =>
  Object.fromEntries(REASONS.map((code) => [code, t(`${KEY}.reasons.${code}`)])),
)

function formatValues(values = {}) {
  return Object.fromEntries(
    Object.entries(values).map(([key, value]) => [
      key,
      typeof value === 'number' ? number(value, 1) : value,
    ]),
  )
}

/** Weeks given for other terms, offered while this one is still empty. */
const startFrom = computed(() =>
  editable.value && draft.value.size === 0 && status.value !== 'submitted'
    ? history.value.slice(0, 2)
    : [],
)

const verdict = computed(() => {
  if (summary.value.short) return 'short'
  if (summary.value.tight) return 'tight'
  return summary.value.loadHours > 0 ? 'within' : 'free'
})

const verdictText = computed(() =>
  verdict.value === 'free'
    ? t(`${KEY}.range.free`, { open: number(summary.value.openHours, 1) })
    : t(`${KEY}.range.${verdict.value}`, {
        open: number(summary.value.openHours, 1),
        load: number(summary.value.loadHours, 1),
      }),
)

const statCells = computed(() => [
  {
    key: 'open',
    icon: 'bi bi-unlock',
    label: t(`${KEY}.stats.open`),
    value: summary.value.openHours,
    note: t(`${KEY}.stats.openNote`, { total: number(summary.value.weekHours, 1) }),
  },
  {
    key: 'preferred',
    icon: 'bi bi-star',
    label: t(`${KEY}.stats.preferred`),
    value: summary.value.preferredHours,
    note: t(`${KEY}.stats.preferredNote`),
  },
  {
    key: 'closed',
    icon: 'bi bi-x-circle',
    label: t(`${KEY}.stats.closed`),
    value: summary.value.closedHours,
    note:
      summary.value.unexplainedHours > 0
        ? t(`${KEY}.stats.closedUnexplained`, { hours: number(summary.value.unexplainedHours, 1) })
        : t(`${KEY}.stats.closedNote`),
    tone: summary.value.unexplainedHours > 0 ? 'warn' : '',
  },
  {
    key: 'load',
    icon: 'bi bi-easel',
    label: t(`${KEY}.stats.load`),
    value: summary.value.loadHours,
    note: summary.value.sections
      ? t(countKey(`${KEY}.stats.loadNote`, summary.value.sections), {
          count: summary.value.sections,
        })
      : t(`${KEY}.stats.loadNone`),
    tone: summary.value.short ? 'warn' : '',
  },
])

const showBar = computed(
  () =>
    editable.value &&
    Boolean(term.value) &&
    (dirty.value || (submittable.value && status.value !== 'submitted')),
)

const barTitle = computed(() => {
  if (dirty.value) return t(`${KEY}.unsaved.title`)
  return status.value === 'draft' ? t(`${KEY}.unsaved.draftTitle`) : t(`${KEY}.unsaved.noneTitle`)
})

const barText = computed(() => {
  if (dirty.value)
    return submittable.value ? t(`${KEY}.unsaved.text`) : t(`${KEY}.unsaved.textLegacy`)
  return status.value === 'draft' ? t(`${KEY}.unsaved.draftText`) : t(`${KEY}.unsaved.noneText`)
})
</script>

<style scoped>
.sa {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
  padding-bottom: 96px;
}

@media (max-width: 560px) {
  .sa {
    padding-bottom: 148px;
  }
}

/* ---- Hero ----------------------------------------------------------------------- */

.sh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #ecfdf5, #d1fae5 55%, #a7f3d0);
  box-shadow: var(--ot-shadow-sm);
}

.sh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.sh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(8px);
}

.sh__orb--a {
  inset-block-start: -120px;
  inset-inline-end: -50px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(5, 150, 105, 0.2), transparent 70%);
  animation: ot-drift 15s var(--ot-ease-in-out) infinite;
}

.sh__orb--b {
  inset-block-end: -150px;
  inset-inline-start: 16%;
  width: 250px;
  height: 250px;
  background: radial-gradient(circle at 60% 40%, rgba(14, 165, 233, 0.13), transparent 70%);
  animation: ot-drift 19s var(--ot-ease-in-out) infinite reverse;
}

.sh__grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #047857 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #047857 8%, transparent) 1px, transparent 1px);
  background-size: 28px 28px;
  mask-image: radial-gradient(circle at 88% 4%, #000, transparent 72%);
}

.sh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

/* ---- Three days standing in depth ------------------------------------------------ */

.sh__rig {
  flex: none;
  width: 92px;
  height: 80px;
  perspective: 620px;
}

.sh__rig-inner {
  position: relative;
  width: 100%;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(52deg) rotateZ(-32deg);
  animation: rig-in 900ms var(--ot-ease-out) backwards;
}

@keyframes rig-in {
  from {
    opacity: 0;
    transform: rotateX(52deg) rotateZ(-32deg) translateZ(-36px);
  }
}

.sh__card {
  position: absolute;
  inset: 0;
  margin: auto;
  width: 26px;
  height: 58px;
  border-radius: 7px;
  box-shadow: 0 12px 22px rgba(4, 120, 87, 0.22);
}

.sh__card--a {
  background: linear-gradient(160deg, #a7f3d0, #34d399);
  transform: translateZ(4px) translateX(-30px);
}

.sh__card--b {
  background: linear-gradient(160deg, #d1fae5, #6ee7b7);
  transform: translateZ(14px);
  animation: card-float 5s var(--ot-ease-in-out) infinite;
}

.sh__card--c {
  background: linear-gradient(160deg, #fecaca, #fca5a5);
  transform: translateZ(4px) translateX(30px);
}

@keyframes card-float {
  50% {
    transform: translateZ(24px);
  }
}

.sh__text {
  flex: 1;
  min-width: 0;
}

.sh__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 700;
  color: #064e3b;
  letter-spacing: var(--ot-track-tight);
}

.sh__subtitle {
  margin: 5px 0 0;
  max-width: 64ch;
  font-size: var(--ot-t-sm);
  color: #047857;
  line-height: var(--ot-lh-base);
}

/* ---- Stats -------------------------------------------------------------------------- */

.sh__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #047857 14%, transparent);
  background: color-mix(in srgb, #047857 14%, transparent);
}

.stat {
  padding: 13px 20px;
  background: color-mix(in srgb, #ecfdf5 82%, transparent);
  animation: ot-settle 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--s) * 70ms + 120ms);
}

.stat__label {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  text-transform: uppercase;
  color: #047857;
}

.stat__label i {
  font-size: 11px;
}

.stat__value {
  display: flex;
  flex-wrap: wrap;
  align-items: baseline;
  gap: 2px 7px;
  margin: 3px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: #064e3b;
  font-variant-numeric: tabular-nums;
}

.stat__value--warn {
  color: #92400e;
}

.stat__value small {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #047857;
  opacity: 0.85;
}

@media (max-width: 900px) {
  .sh__body {
    flex-wrap: wrap;
  }

  .sh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 560px) {
  .sh__body {
    padding: 18px;
  }

  .sh__rig {
    display: none;
  }

  .stat {
    padding: 11px 14px;
  }
}

/* ---- The week --------------------------------------------------------------------- */

.panel {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
  padding: 18px 20px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.panel__head {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px 16px;
}

.panel__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  color: var(--ot-text);
}

.panel__hint {
  margin: 3px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

.verdict {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 12px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.verdict i {
  font-size: 11px;
}

.verdict--within {
  background: color-mix(in srgb, var(--ot-emerald) 15%, transparent);
  color: #047857;
}

/* ---- What stops it being saved ------------------------------------------------------ */

.issues {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.issue {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 9px 13px;
  border: 1px solid color-mix(in srgb, var(--ot-amber) 30%, transparent);
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-amber) 8%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #92400e;
  line-height: var(--ot-lh-snug);
}

.issue i {
  flex: none;
  margin-top: 1px;
  font-size: 12px;
}

.issue--server {
  border-color: color-mix(in srgb, var(--ot-danger) 30%, transparent);
  background: color-mix(in srgb, var(--ot-danger) 7%, var(--ot-surface));
  color: #be123c;
}

/* ---- Unsaved changes ----------------------------------------------------------------- */

.savebar {
  position: fixed;
  inset-block-end: 16px;
  inset-inline: 24px;
  z-index: 900;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 14px;
  max-width: 720px;
  margin: 0 auto;
  padding: 12px 18px;
  border: 1px solid color-mix(in srgb, var(--ot-emerald) 28%, transparent);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
}

.savebar__text {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.savebar__text strong {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.savebar__text span {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.savebar__actions {
  flex: none;
  display: flex;
  align-items: center;
  gap: 8px;
}

@media (max-width: 560px) {
  .savebar {
    inset-inline: 12px;
    border-radius: var(--ot-r-lg);
  }
}

.bar-enter-active,
.bar-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.bar-enter-from,
.bar-leave-to {
  opacity: 0;
  transform: translateY(14px);
}

/* ---- Loading, empty, error -------------------------------------------------------------- */

.skel-stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.skel {
  height: 128px;
  border-radius: var(--ot-r-xl);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 25%,
    color-mix(in srgb, var(--ot-surface-3) 55%, #fff) 37%,
    var(--ot-surface-3) 63%
  );
  background-size: 400% 100%;
  animation: ot-sweep 1.5s var(--ot-ease-in-out) infinite;
  animation-delay: calc(var(--i) * 90ms);
}

.sempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
}

.sempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.sempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  color: var(--ot-text);
}

.sempty__text {
  margin: 0 0 6px;
  max-width: 46ch;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-base);
}

.swap-enter-active,
.swap-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease);
}

.swap-enter-from,
.swap-leave-to {
  opacity: 0;
  transform: translateY(6px);
}

@media (prefers-reduced-motion: reduce) {
  .sh__orb,
  .sh__rig-inner,
  .sh__card,
  .skel {
    animation: none;
  }
}

/* ---- The body, a week to start from, the notes (Phase 6, step 2) ---------------------- */

.sa__body {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.sa__body.is-busy {
  opacity: 0.6;
  pointer-events: none;
}

.start {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
  padding: 12px 16px;
  border: 1px dashed color-mix(in srgb, var(--ot-emerald) 45%, var(--ot-border-strong));
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-emerald) 5%, var(--ot-surface));
}

.start__icon {
  color: #047857;
}

.start__text {
  flex: 1 1 200px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.start__btn {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  height: 36px;
  padding: 0 14px;
  border: 1px solid color-mix(in srgb, var(--ot-emerald) 45%, transparent);
  border-radius: 10px;
  background: var(--ot-surface);
  color: #047857;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
}

.start__btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.panel--pair {
  grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr);
  align-items: start;
  gap: 18px 24px;
}

@media (max-width: 900px) {
  .panel--pair {
    grid-template-columns: minmax(0, 1fr);
  }
}

.notes {
  display: grid;
  gap: 5px;
  min-width: 0;
}

.notes__title {
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.notes__hint {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

.notes__field {
  width: 100%;
  min-height: 96px;
  padding: 10px 12px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 12px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  resize: vertical;
}

.notes__field:focus-visible {
  outline: none;
  border-color: var(--ot-emerald);
  box-shadow: 0 0 0 4px color-mix(in srgb, var(--ot-emerald) 14%, transparent);
}

.notes__count {
  justify-self: end;
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
  font-variant-numeric: tabular-nums;
}

.issue--block {
  border-color: color-mix(in srgb, var(--ot-danger) 30%, transparent);
  background: color-mix(in srgb, var(--ot-danger) 7%, var(--ot-surface));
  color: #be123c;
}

.verdict--tight {
  background: color-mix(in srgb, var(--ot-amber) 20%, transparent);
  color: #92400e;
}

.verdict--short {
  background: color-mix(in srgb, var(--ot-danger) 14%, transparent);
  color: #be123c;
}

.verdict--free {
  background: color-mix(in srgb, var(--ot-emerald) 15%, transparent);
  color: #047857;
}
</style>
