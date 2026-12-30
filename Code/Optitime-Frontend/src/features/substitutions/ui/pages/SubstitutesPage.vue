<template>
  <div class="qp sp">
    <!-- Hero -->
    <header class="qh sp__hero">
      <div class="qh__cover" aria-hidden="true">
        <span class="qh__orb qh__orb--a"></span>
        <span class="qh__orb qh__orb--b"></span>
        <span class="qh__mesh"></span>
      </div>

      <div class="qh__body">
        <div class="qh__rig" aria-hidden="true">
          <div class="qh__rig-inner">
            <span class="qh__box qh__box--base"></span>
            <span class="qh__box qh__box--top">
              <i class="bi bi-person-arms-up qh__face"></i>
            </span>
          </div>
        </div>
        <div class="qh__text">
          <h1 class="qh__title">{{ t(`${KEY}.title`) }}</h1>
          <p class="qh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
        </div>
      </div>

      <dl class="qh__stats sp__stats">
        <div v-for="(stat, index) in stats" :key="stat.key" class="stat" :style="{ '--s': index }">
          <dt class="stat__label">
            <i :class="stat.icon" aria-hidden="true"></i>
            {{ t(`${KEY}.stats.${stat.key}`) }}
          </dt>
          <dd class="stat__value" :class="stat.tone ? `stat__value--${stat.tone}` : ''">
            <AppCountUp :delay="index * 80" :value="Number(counts[stat.key] || 0)" />
          </dd>
        </div>
      </dl>
    </header>

    <!-- One leave's lectures -->
    <section v-if="filters.leave" class="sp__leave">
      <i class="bi bi-luggage" aria-hidden="true"></i>
      <span>{{
        leaveRow
          ? t(`${KEY}.leaveFilter`, {
              name: localName(leaveRow.original),
              dates: leaveLine(leaveRow.leave, t, locale),
            })
          : t(`${KEY}.leaveFilterPlain`)
      }}</span>
      <button type="button" class="sp__leave-clear" @click="filters.leave = ''">
        <i class="bi bi-x-lg" aria-hidden="true"></i>{{ t(`${KEY}.clearLeave`) }}
      </button>
    </section>

    <!-- The states, and a search -->
    <div class="qbar">
      <div class="qbar__chips" role="group" :aria-label="t(`${KEY}.statesLabel`)">
        <button
          v-for="state in STATES"
          :key="state"
          type="button"
          class="fchip"
          :class="{ 'is-on': filters.state === state }"
          :aria-pressed="filters.state === state ? 'true' : 'false'"
          @click="filters.state = state"
        >
          {{ t(`${KEY}.states.${state}`) }}
          <span v-if="chipCount(state) !== null" class="fchip__count">{{
            number(chipCount(state))
          }}</span>
        </button>
      </div>
      <label class="qbar__search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input
          v-model="filters.search"
          type="search"
          :placeholder="t(`${KEY}.search`)"
          :aria-label="t(`${KEY}.search`)"
        />
      </label>
    </div>

    <section v-if="loadError" class="qempty" role="alert">
      <span class="qempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
      <h2 class="qempty__title">{{ t(`${KEY}.errors.title`) }}</h2>
      <p class="qempty__text">{{ loadError }}</p>
      <AppButton icon="bi bi-arrow-clockwise" @click="reload">{{ t(`${KEY}.retry`) }}</AppButton>
    </section>

    <section v-else-if="loading" class="sp__wait" aria-busy="true">
      <span v-for="n in 3" :key="n" class="sp__skel" :style="{ '--i': n }"></span>
    </section>

    <section v-else-if="!days.length" class="qempty">
      <span class="qempty__icon"
        ><i
          :class="filters.state === 'open' ? 'bi bi-emoji-smile' : 'bi bi-person-check'"
          aria-hidden="true"
        ></i
      ></span>
      <h2 class="qempty__title">
        {{ t(`${KEY}.empty.${filters.state === 'open' ? 'open' : 'other'}.title`) }}
      </h2>
      <p class="qempty__text">
        {{ t(`${KEY}.empty.${filters.state === 'open' ? 'open' : 'other'}.text`) }}
      </p>
    </section>

    <!-- The lectures, by date -->
    <ol v-else class="sp__days">
      <li v-for="day in days" :key="day.date" class="sp__day">
        <h2 class="sp__date">
          <i class="bi bi-calendar-event" aria-hidden="true"></i>
          {{ sayDate(day.date) }}
          <small>{{ t(`${KEY}.dayCount`, { n: number(day.items.length) }) }}</small>
        </h2>
        <ul class="sp__rows">
          <li v-for="row in day.items" :key="row.id">
            <button
              type="button"
              class="srow"
              :class="[
                `is-${row.state}`,
                {
                  'is-open': panel.sessionId === row.sitting?.id && panel.open,
                  'is-static': !canManage,
                },
              ]"
              :tabindex="canManage ? 0 : -1"
              @click="canManage && openPanel(row.sitting.id)"
            >
              <span class="srow__time" dir="ltr"
                >{{ row.sitting?.start }}–{{ row.sitting?.end }}</span
              >
              <span class="srow__body">
                <span class="srow__course">
                  <bdi class="srow__code">{{ row.sitting?.course?.code }}</bdi>
                  {{ localName(row.sitting?.course) }}
                </span>
                <span class="srow__meta">
                  <span
                    ><i
                      :class="
                        row.sitting?.component === 'lab' ? 'bi bi-pc-display' : 'bi bi-easel2'
                      "
                      aria-hidden="true"
                    ></i
                    >{{ row.sitting?.section || '—' }}</span
                  >
                  <span v-if="row.sitting?.room"
                    ><i class="bi bi-door-open" aria-hidden="true"></i
                    >{{ row.sitting.room.code || localName(row.sitting.room) }}</span
                  >
                  <span v-if="row.original"
                    ><i class="bi bi-person-video3" aria-hidden="true"></i
                    >{{ localName(row.original) }}</span
                  >
                  <span v-if="row.leave" class="srow__leave"
                    ><i class="bi bi-luggage" aria-hidden="true"></i
                    >{{ t(`${KEY}.leaveTypes.${row.leave.type}`) }}</span
                  >
                  <span v-else-if="row.apology" class="srow__leave"
                    ><i class="bi bi-person-dash" aria-hidden="true"></i
                    >{{ t(`${KEY}.apology`) }}</span
                  >
                </span>
              </span>
              <span class="srow__state">
                <i :class="STATE_ICONS[row.state]" aria-hidden="true"></i>
                {{ stateText(row, t, locale) }}
              </span>
              <i v-if="canManage" class="bi bi-chevron-left srow__chev" aria-hidden="true"></i>
            </button>
          </li>
        </ul>
      </li>
    </ol>
  </div>

  <AppSidePanel
    :close-label="t(`${KEY}.panel.close`)"
    :eyebrow="t(`${KEY}.panel.eyebrow`)"
    icon="bi bi-person-arms-up"
    :open="panel.open"
    :title="panelTitle"
    tone="emerald"
    @close="closePanel"
  >
    <SubstituteCandidates
      :busy="panel.busy"
      :data="panel.data"
      :error="panel.error"
      :loading="panel.loading"
      :manage="canManage || Boolean(panel.data?.can_manage)"
      :problems="panel.problems"
      @confirm="confirmProposed"
      @confirm-now="(id) => propose(id, true)"
      @mark-needed="markNeeded()"
      @propose="(id) => propose(id, false)"
      @withdraw="withdraw"
    />
  </AppSidePanel>
</template>

<script setup>
/**
 * Substitutes for the lectures of teachers away (Phase 6, step 9, part 3):
 * the lectures waiting for one, proposed, confirmed or ended, by date, with
 * the teacher and the leave behind each; opened, the teachers who could
 * stand in, best first, to propose and confirm. The coordinator arranges;
 * deans, heads and academic affairs follow theirs.
 */
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import { leaveLine, stateText } from '@/features/substitutions/lib/substitutes'
import { useSubstitutesPage } from '@/features/substitutions/model/composables/useSubstitutesPage'
import SubstituteCandidates from '@/features/substitutions/ui/components/SubstituteCandidates.vue'
import { number, sayDate } from '@/lib/formats'
import { localName } from '@/lib/names'

const FSI = String.fromCharCode(0x2068)
const PDI = String.fromCharCode(0x2069)

const STATE_ICONS = {
  needed: 'bi bi-person-exclamation',
  proposed: 'bi bi-person-plus',
  confirmed: 'bi bi-person-check-fill',
  cancelled: 'bi bi-slash-circle',
}

const { t, locale } = useI18n()
const {
  KEY,
  STATES,
  loading,
  loadError,
  filters,
  days,
  counts,
  canManage,
  leaveRow,
  reload,
  panel,
  openPanel,
  closePanel,
  propose,
  confirmProposed,
  withdraw,
  markNeeded,
} = useSubstitutesPage()

const stats = [
  { key: 'needed', icon: 'bi bi-person-exclamation', tone: 'warn' },
  { key: 'proposed', icon: 'bi bi-person-plus' },
  { key: 'confirmed', icon: 'bi bi-person-check' },
  { key: 'this_week', icon: 'bi bi-calendar-week' },
  { key: 'leaves', icon: 'bi bi-luggage' },
]

const panelTitle = computed(() => {
  const sitting = panel.data?.sitting ?? panel.data?.substitution?.sitting
  if (!sitting) return t(`${KEY}.panel.title`)
  // The code isolated, so the date's day stays with its month in Arabic.
  const code = sitting.course?.code ? `${FSI}${sitting.course.code}${PDI} · ` : ''
  return `${code}${sayDate(sitting.date, locale.value, { weekday: false })}`
})

function chipCount(state) {
  if (state === 'open') return Number(counts.value.needed || 0) + Number(counts.value.proposed || 0)
  if (['needed', 'proposed', 'confirmed'].includes(state)) return Number(counts.value[state] || 0)
  return null
}
</script>

<style scoped src="@/features/room-bookings/ui/styles/bookings-page.css"></style>
<style scoped>
.sp {
  gap: 16px;
}

/* A warm hero: lectures waiting for someone to give them. */
.sp__hero {
  background: linear-gradient(135deg, #fffbeb, #fef3c7 55%, #d1fae5);
}

.sp__stats {
  grid-template-columns: repeat(5, minmax(0, 1fr));
}

@media (max-width: 1100px) {
  .sp__stats {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }
}

@media (max-width: 600px) {
  .sp__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

.sp__leave {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  padding: 12px 16px;
  border: 1px solid color-mix(in srgb, #d97706 30%, transparent);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, #fef3c7 70%, var(--ot-surface));
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: #92400e;
}

.sp__leave-clear {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin-inline-start: auto;
  padding: 4px 12px;
  border: 1px solid color-mix(in srgb, #d97706 35%, transparent);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #92400e;
  cursor: pointer;
}

.sp__wait {
  display: grid;
  gap: 12px;
}

.sp__skel {
  height: 110px;
  border-radius: var(--ot-r-xl);
  background: linear-gradient(90deg, var(--ot-surface-3), var(--ot-surface-2), var(--ot-surface-3));
  background-size: 200% 100%;
  animation: ot-shimmer 1.2s var(--ot-ease) infinite;
  animation-delay: calc(var(--i) * 90ms);
}

/* ---- The lectures, by date ---- */

.sp__days {
  display: grid;
  gap: 18px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.sp__date {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0 0 8px;
  font-size: var(--ot-t-base);
  font-weight: 700;
  color: var(--ot-text);
}

.sp__date small {
  padding: 1px 9px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.sp__rows {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.srow {
  --tone: #d97706;
  display: grid;
  grid-template-columns: 96px minmax(0, 1fr) auto 18px;
  align-items: center;
  gap: 14px;
  width: 100%;
  padding: 12px 16px;
  border: 1px solid var(--ot-border-soft);
  border-inline-start: 4px solid var(--tone);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  transition:
    transform var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.srow:hover,
.srow.is-open {
  transform: translateY(-1px);
  box-shadow: 0 12px 26px -20px rgba(15, 23, 42, 0.55);
}

.srow.is-open {
  border-color: color-mix(in srgb, var(--tone) 45%, transparent);
}

.srow.is-static {
  cursor: default;
}

.srow.is-static:hover {
  transform: none;
  box-shadow: none;
}

.srow:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.srow.is-proposed {
  --tone: #2563eb;
}

.srow.is-confirmed {
  --tone: #059669;
}

.srow.is-cancelled {
  --tone: #94a3b8;
  opacity: 0.8;
}

.srow__time {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  font-variant-numeric: tabular-nums;
}

.srow__body {
  display: grid;
  gap: 4px;
  min-width: 0;
}

.srow__course {
  overflow: hidden;
  font-size: var(--ot-t-base);
  font-weight: 600;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.srow__code {
  margin-inline-end: 6px;
  color: color-mix(in srgb, var(--tone) 80%, #0f172a);
}

.srow__meta {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 12px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.srow__meta span {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

.srow__leave {
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  background: #fef3c7;
  color: #92400e;
}

.srow__state {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  max-width: 260px;
  padding: 5px 12px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 12%, transparent);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: color-mix(in srgb, var(--tone) 80%, #0f172a);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.srow__chev {
  color: var(--ot-text-faint);
}

html[dir='ltr'] .srow__chev {
  transform: scaleX(-1);
}

@media (max-width: 760px) {
  .srow {
    grid-template-columns: minmax(0, 1fr) 18px;
    gap: 8px 10px;
  }

  .srow__time {
    grid-column: 1;
  }

  .srow__body {
    grid-column: 1;
  }

  .srow__state {
    grid-column: 1;
    justify-self: start;
    max-width: 100%;
  }

  .srow__chev {
    grid-column: 2;
    grid-row: 1 / span 3;
  }
}

@media (prefers-reduced-motion: reduce) {
  .sp__skel {
    animation: none;
  }

  .srow {
    transition: none;
  }
}
</style>
