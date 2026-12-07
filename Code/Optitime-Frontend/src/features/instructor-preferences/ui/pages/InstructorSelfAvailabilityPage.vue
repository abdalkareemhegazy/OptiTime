<template>
  <AppShell :page-title="t('routes.instructorSelfAvailability')">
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

          <div class="sh__actions">
            <AppActionButton
              v-if="can.edit.value"
              icon="bi bi-eraser"
              variant="ghost"
              @click="clearAll"
            >
              {{ t(`${KEY}.actions.clearAll`) }}
            </AppActionButton>
          </div>
        </div>

        <dl class="sh__stats">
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
              <AppCountUp :delay="index * 80" :value="stat.value" />
              <small v-if="stat.note">{{ stat.note }}</small>
            </dd>
          </div>
        </dl>
      </header>

      <transition name="swap" mode="out-in">
        <section v-if="!can.view.value" key="forbidden" class="sempty">
          <span class="sempty__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
          <h2 class="sempty__title">{{ t(`${KEY}.empty.forbiddenTitle`) }}</h2>
          <p class="sempty__text">{{ t(`${KEY}.empty.forbiddenText`) }}</p>
        </section>

        <div v-else-if="loading" key="loading" class="skel-stack" aria-busy="true">
          <div v-for="n in 3" :key="n" class="skel" :style="{ '--i': n }"></div>
        </div>

        <section v-else-if="loadError" key="error" class="sempty">
          <span class="sempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
          <h2 class="sempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
          <p class="sempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
          <AppActionButton icon="bi bi-arrow-clockwise" @click="retry">
            {{ t(`${KEY}.actions.retry`) }}
          </AppActionButton>
        </section>

        <section v-else-if="!grid.days.length || !grid.slots.length" key="noweek" class="sempty">
          <span class="sempty__icon"><i class="bi bi-calendar-x" aria-hidden="true"></i></span>
          <h2 class="sempty__title">{{ t(`${KEY}.empty.noWeekTitle`) }}</h2>
          <p class="sempty__text">{{ t(`${KEY}.empty.noWeekText`) }}</p>
        </section>

        <div v-else key="week" class="panel">
          <header class="panel__head">
            <div>
              <h2 class="panel__title">{{ t(`${KEY}.sections.weekTitle`) }}</h2>
              <p class="panel__hint">{{ t(`${KEY}.sections.weekHint`) }}</p>
            </div>
            <span v-if="range" class="verdict" :class="`verdict--${verdict}`">
              <i :class="VERDICT_ICONS[verdict]" aria-hidden="true"></i>
              {{
                t(`${KEY}.range.${verdict}`, {
                  min: range.min,
                  max: range.max,
                  hours: summary.hours,
                })
              }}
            </span>
          </header>

          <!-- Anything that would stop this being saved, each said plainly -->
          <ul v-if="problems.length" class="issues">
            <li v-for="problem in problems" :key="problem.code" class="issue">
              <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
              {{ t(`${KEY}.issues.${problem.code}`, problem.values ?? {}) }}
            </li>
          </ul>

          <p v-if="serverError" class="issue issue--server">
            <i class="bi bi-x-octagon-fill" aria-hidden="true"></i>
            {{ serverError }}
          </p>

          <AvailabilityGrid
            :day-labels="dayLabels"
            :days="grid.days"
            :disabled="!can.edit.value || saving"
            :slots="grid.slots"
            :state-of="cellState"
            @day="setDay"
            @toggle="toggle"
          />
        </div>
      </transition>
    </div>

    <!-- Unsaved changes -->
    <transition name="bar">
      <div v-if="dirty && can.edit.value" class="savebar">
        <span class="savebar__text">
          <strong>{{ t(`${KEY}.unsaved.title`) }}</strong>
          <span>{{ t(`${KEY}.unsaved.text`) }}</span>
        </span>
        <div class="savebar__actions">
          <AppActionButton :disabled="saving" variant="quiet" @click="reset">
            {{ t(`${KEY}.actions.reset`) }}
          </AppActionButton>
          <AppActionButton icon="bi bi-check2" :loading="saving" variant="primary" @click="save">
            {{ saving ? t(`${KEY}.actions.saving`) : t(`${KEY}.actions.save`) }}
          </AppActionButton>
        </div>
      </div>
    </transition>
  </AppShell>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppShell from '@/components/layout/AppShell.vue'
import { DAYS } from '@/features/instructor-preferences/lib/availability'
import { useInstructorAvailabilityPage } from '@/features/instructor-preferences/model/composables/useInstructorAvailabilityPage'
import AvailabilityGrid from '@/features/instructor-preferences/ui/components/AvailabilityGrid.vue'

const KEY = 'pages.instructorSelfAvailability'

const VERDICT_ICONS = {
  within: 'bi bi-check2-circle',
  under: 'bi bi-arrow-down-circle',
  over: 'bi bi-exclamation-triangle-fill',
}

const { t } = useI18n()

const {
  loading,
  loadError,
  saving,
  serverError,
  can,
  grid,
  range,
  summary,
  problems,
  dirty,
  cellState,
  toggle,
  setDay,
  clearAll,
  reset,
  save,
  retry,
} = useInstructorAvailabilityPage()

/** Day names come from the shared block, so every screen spells them alike. */
const dayLabels = computed(() =>
  Object.fromEntries(DAYS.map((day) => [day, t(`common.days.${day}`)])),
)

const verdict = computed(() => {
  if (summary.value.over) return 'over'
  if (summary.value.under) return 'under'
  return 'within'
})

const statCells = computed(() => [
  {
    key: 'free',
    icon: 'bi bi-unlock',
    label: t(`${KEY}.stats.free`),
    value: summary.value.free,
    note: t(`${KEY}.stats.freeNote`, { total: summary.value.openPerWeek }),
  },
  {
    key: 'preferred',
    icon: 'bi bi-star',
    label: t(`${KEY}.stats.preferred`),
    value: summary.value.preferred,
    note: t(`${KEY}.stats.preferredNote`),
  },
  {
    key: 'unavailable',
    icon: 'bi bi-x-circle',
    label: t(`${KEY}.stats.unavailable`),
    value: summary.value.unavailable,
    note: t(`${KEY}.stats.unavailableNote`),
  },
  {
    key: 'hours',
    icon: 'bi bi-clock-history',
    label: t(`${KEY}.stats.hours`),
    value: summary.value.hours,
    note: range.value
      ? t(`${KEY}.stats.hoursNote`, { min: range.value.min, max: range.value.max })
      : t(`${KEY}.stats.hoursNoRange`),
    tone: summary.value.over || summary.value.under ? 'warn' : '',
  },
])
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
  animation: drift 15s var(--ot-ease-in-out) infinite;
}

.sh__orb--b {
  inset-block-end: -150px;
  inset-inline-start: 16%;
  width: 250px;
  height: 250px;
  background: radial-gradient(circle at 60% 40%, rgba(14, 165, 233, 0.13), transparent 70%);
  animation: drift 19s var(--ot-ease-in-out) infinite reverse;
}

@keyframes drift {
  50% {
    transform: translate3d(-20px, 14px, 0) scale(1.07);
  }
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
  font-weight: 900;
  color: #064e3b;
  letter-spacing: -0.01em;
}

.sh__subtitle {
  margin: 5px 0 0;
  max-width: 64ch;
  font-size: var(--ot-t-sm);
  color: #047857;
  line-height: 1.6;
}

.sh__actions {
  flex: none;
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
  animation: stat-in 520ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--s) * 70ms + 120ms);
}

@keyframes stat-in {
  from {
    opacity: 0;
    transform: translateY(7px);
  }
}

.stat__label {
  display: flex;
  align-items: center;
  gap: 6px;
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.04em;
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
  font-weight: 900;
  color: #064e3b;
  font-variant-numeric: tabular-nums;
}

.stat__value--warn {
  color: #92400e;
}

.stat__value small {
  font-size: 0.64rem;
  font-weight: 700;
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

  .sh__actions {
    width: 100%;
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
  font-weight: 800;
  color: var(--ot-text);
}

.panel__hint {
  margin: 3px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: 1.55;
}

.verdict {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 4px 12px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 800;
}

.verdict i {
  font-size: 11px;
}

.verdict--within {
  background: color-mix(in srgb, var(--ot-emerald) 15%, transparent);
  color: #047857;
}

.verdict--under {
  background: color-mix(in srgb, var(--ot-cyan) 16%, transparent);
  color: #0e7490;
}

.verdict--over {
  background: color-mix(in srgb, var(--ot-amber) 20%, transparent);
  color: #92400e;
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
  font-weight: 700;
  color: #92400e;
  line-height: 1.5;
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
  font-weight: 800;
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
  animation: shimmer 1.5s var(--ot-ease-in-out) infinite;
  animation-delay: calc(var(--i) * 90ms);
}

@keyframes shimmer {
  from {
    background-position: 100% 0;
  }
  to {
    background-position: 0 0;
  }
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
  font-weight: 800;
  color: var(--ot-text);
}

.sempty__text {
  margin: 0 0 6px;
  max-width: 46ch;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.6;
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
</style>
