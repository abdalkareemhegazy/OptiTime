<template>
  <div class="ap">
    <!-- Hero -->
    <header class="ah">
      <div class="ah__cover" aria-hidden="true">
        <span class="ah__orb ah__orb--a"></span>
        <span class="ah__orb ah__orb--b"></span>
        <span class="ah__stamp"><i class="bi bi-patch-check"></i></span>
      </div>
      <div class="ah__body">
        <span class="ah__badge" aria-hidden="true"
          ><i class="bi bi-clipboard2-check-fill"></i
        ></span>
        <div class="ah__text">
          <h1 class="ah__title">{{ t(`${KEY}.approvals.title`) }}</h1>
          <p class="ah__subtitle">{{ t(`${KEY}.approvals.subtitle`) }}</p>
        </div>
        <div class="ah__actions">
          <AppButton icon="bi bi-layers" tag="RouterLink" :to="{ name: 'timetable-versions' }">
            {{ t(`${KEY}.actions.allVersions`) }}
          </AppButton>
        </div>
      </div>
      <dl v-if="!loadError" class="ah__stats">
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
          </dd>
        </div>
      </dl>
    </header>

    <transition name="swap" mode="out-in">
      <div v-if="loading" key="loading" class="skel-stack" aria-busy="true">
        <div v-for="n in 3" :key="n" class="skel" :style="{ '--i': n }"></div>
      </div>

      <section v-else-if="loadError" key="error" class="oempty">
        <span class="oempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
        <h2 class="oempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
        <p class="oempty__text">{{ t(loadError) }}</p>
        <AppButton icon="bi bi-arrow-clockwise" @click="reload">
          {{ t(`${KEY}.actions.retry`) }}
        </AppButton>
      </section>

      <!-- ================= One version, to decide on ================= -->
      <div v-else-if="current.id" :key="`work-${current.id}`" class="aw">
        <div class="aw__bar">
          <button type="button" class="aw__back" @click="deselect">
            <i class="bi bi-arrow-right aw__back-icon" aria-hidden="true"></i>
            {{ t(`${KEY}.approvals.inbox`) }}
            <span v-if="stats.submitted + stats.approved" class="aw__back-count">{{
              stats.submitted + stats.approved
            }}</span>
          </button>
        </div>

        <div v-if="current.loading && !current.version" class="skel" aria-busy="true"></div>

        <section v-else-if="current.error" class="oempty">
          <span class="oempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
          <p class="oempty__text">{{ t(current.error) }}</p>
          <AppButton icon="bi bi-arrow-clockwise" @click="select(current.id)">
            {{ t(`${KEY}.actions.retry`) }}
          </AppButton>
        </section>

        <template v-else-if="current.version">
          <!-- What it is, and the decision -->
          <section class="aw__head" :class="`is-${current.version.status}`">
            <div class="aw__titles">
              <p class="aw__eyebrow">
                {{ scopeLabel(current.version, locale) }}
                <span aria-hidden="true">·</span>
                {{ localName(current.version.term) }}
              </p>
              <h2 class="aw__title">
                {{ versionLabel(current.version) }}
                <span v-if="current.version.name" class="aw__no"
                  >#{{ current.version.version_no }}</span
                >
              </h2>
              <div class="aw__chips">
                <VersionStatus :status="current.version.status" hint />
                <span class="aw__chip">
                  <i :class="SOURCE_ICONS[current.version.source]" aria-hidden="true"></i>
                  {{ t(`${KEY}.sources.${current.version.source}`) }}
                </span>
                <span v-if="current.version.in_force" class="aw__chip is-force">
                  <i class="bi bi-broadcast-pin" aria-hidden="true"></i>{{ t(`${KEY}.inForce`) }}
                </span>
                <span v-if="submittedLine" class="aw__meta">{{ submittedLine }}</span>
              </div>
            </div>
            <div class="aw__decide">
              <AppButton
                v-if="replaced"
                icon="bi bi-layout-split"
                variant="quiet"
                @click="compareWithInForce"
              >
                {{ t(`${KEY}.actions.compareInForce`) }}
              </AppButton>
              <AppButton
                v-if="current.version.can?.return"
                icon="bi bi-arrow-return-left"
                variant="ghost"
                @click="decide('return')"
              >
                {{ t(`${KEY}.actions.return`) }}
              </AppButton>
              <AppButton
                v-if="current.version.can?.approve"
                icon="bi bi-patch-check"
                variant="primary"
                @click="decide('approve')"
              >
                {{ t(`${KEY}.actions.approve`) }}
              </AppButton>
              <AppButton
                v-if="current.version.can?.publish"
                icon="bi bi-broadcast"
                variant="primary"
                @click="decide('publish')"
              >
                {{ t(`${KEY}.actions.publish`) }}
              </AppButton>
            </div>
            <p v-if="current.version.notes" class="aw__notes">
              <i class="bi bi-sticky" aria-hidden="true"></i>
              <span>{{ current.version.notes }}</span>
            </p>
            <p v-if="publishNote" class="aw__publish" :class="`is-${publishNote.tone}`">
              <i :class="publishNote.icon" aria-hidden="true"></i>
              {{ publishNote.text }}
            </p>
          </section>

          <div class="aw__body">
            <!-- Its week -->
            <section class="aw__grid">
              <header class="aw__grid-head">
                <h3>{{ t(`${KEY}.approvals.grid`) }}</h3>
                <p>{{ t(`${KEY}.approvals.gridHint`) }}</p>
              </header>
              <div v-if="current.lecturesLoading" class="skel skel--grid" aria-busy="true"></div>
              <p
                v-else-if="!placement.shown.length && !placement.unplaced.length"
                class="aw__empty"
              >
                {{ t(`${KEY}.approvals.gridEmpty`) }}
              </p>
              <template v-else>
                <TimetableBoard
                  :day-windows="grid.dayWindows"
                  :days="days"
                  :lab-ids="labIds"
                  :note-counts="noteCounts"
                  :selected-id="selectedLectureId"
                  :sessions="placement.shown"
                  :slots="grid.timeSlots"
                  :step-minutes="grid.stepMinutes"
                  @select="selectLecture"
                />
                <p v-if="placement.unplaced.length" class="aw__unplaced">
                  <i class="bi bi-rulers" aria-hidden="true"></i>
                  {{ t(`${KEY}.approvals.unplaced`, { count: placement.unplaced.length }) }}
                </p>
              </template>

              <!-- A comment on the lecture chosen, written where the week is read. Beside
                   the week on a wide screen, the comments tab does this itself. -->
              <transition name="swap">
                <form
                  v-if="selectedLecture && current.version.can?.comment"
                  class="aw__quick"
                  @submit.prevent="quickComment"
                >
                  <label class="aw__quick-label" for="ap-quick">
                    <i class="bi bi-pin-angle-fill" aria-hidden="true"></i>
                    {{ t(`${KEY}.approvals.quickOn`, { lecture: selectedLecture.label }) }}
                  </label>
                  <div class="aw__quick-row">
                    <textarea
                      id="ap-quick"
                      ref="quickEl"
                      v-model="quick"
                      class="aw__quick-input"
                      :maxlength="LIMITS.comment"
                      :placeholder="t(`${KEY}.comments.placeholder`)"
                      rows="2"
                      @keydown.ctrl.enter.prevent="quickComment"
                      @keydown.meta.enter.prevent="quickComment"
                    ></textarea>
                    <div class="aw__quick-actions">
                      <AppButton
                        :disabled="!quick.trim()"
                        icon="bi bi-chat-left-text"
                        :loading="comments.busy.value === 'add'"
                        type="submit"
                        variant="primary"
                      >
                        {{ t(`${KEY}.comments.send`) }}
                      </AppButton>
                      <AppButton icon="bi bi-x-lg" variant="quiet" @click="selectedLectureId = ''">
                        {{ t(`${KEY}.actions.close`) }}
                      </AppButton>
                    </div>
                  </div>
                </form>
              </transition>
            </section>

            <!-- Its checklist, comments and history -->
            <aside class="aw__side">
              <div
                ref="tabsEl"
                class="tabs"
                role="tablist"
                :aria-label="t(`${KEY}.tabs.label`)"
                @keydown="onTabKey"
              >
                <button
                  v-for="item in tabs"
                  :id="`ap-tab-${item.id}`"
                  :key="item.id"
                  type="button"
                  class="tabs__btn"
                  role="tab"
                  :class="{ 'is-on': current.tab === item.id }"
                  aria-controls="ap-pane"
                  :aria-selected="current.tab === item.id ? 'true' : 'false'"
                  :tabindex="current.tab === item.id ? 0 : -1"
                  @click="setTab(item.id)"
                >
                  <i :class="item.icon" aria-hidden="true"></i>
                  <span>{{ t(`${KEY}.tabs.${item.id}`) }}</span>
                  <span v-if="item.count" class="tabs__count">{{ item.count }}</span>
                  <span v-if="item.problem" class="tabs__flag" aria-hidden="true"></span>
                </button>
              </div>
              <div
                id="ap-pane"
                class="aw__pane"
                role="tabpanel"
                :aria-labelledby="`ap-tab-${current.tab}`"
              >
                <template v-if="current.tab === 'checklist'">
                  <ChecklistView
                    :checklist="current.version.checklist"
                    :running="current.busy === 'check'"
                    :stale="Boolean(current.version.stale)"
                  />
                  <AppButton
                    icon="bi bi-clipboard-check"
                    :loading="current.busy === 'check'"
                    @click="runCheck"
                  >
                    {{
                      current.version.checklist
                        ? t(`${KEY}.actions.recheck`)
                        : t(`${KEY}.actions.check`)
                    }}
                  </AppButton>
                </template>
                <CommentsThread
                  v-else-if="current.tab === 'comments'"
                  ref="threadRef"
                  :busy="comments.busy.value"
                  :can-write="Boolean(current.version.can?.comment)"
                  :comments="comments.comments.value"
                  :current-user-id="currentUserId"
                  :lecture="selectedLecture"
                  :loading="comments.loading.value"
                  @add="addComment"
                  @focus="focusLecture"
                  @remove="comments.remove"
                  @resolve="comments.resolve"
                />
                <VersionHistory
                  v-else
                  :history="current.history"
                  :loading="current.historyLoading"
                />
              </div>
            </aside>
          </div>
        </template>
      </div>

      <!-- ================= The inbox ================= -->
      <section v-else-if="!groups.length" key="empty" class="oempty">
        <span class="oempty__icon oempty__icon--brand">
          <i class="bi bi-inbox" aria-hidden="true"></i>
        </span>
        <h2 class="oempty__title">{{ t(`${KEY}.approvals.emptyTitle`) }}</h2>
        <p class="oempty__text">{{ t(`${KEY}.approvals.emptyText`) }}</p>
      </section>

      <div v-else key="inbox" class="ai">
        <section v-for="group in groups" :key="group.key" class="ai__group">
          <h2 class="ai__title">
            <i :class="group.icon" aria-hidden="true"></i>
            {{ t(`${KEY}.approvals.groups.${group.key}`) }}
            <span class="ai__count">{{ group.versions.length }}</span>
          </h2>
          <ul class="ai__list">
            <li
              v-for="(version, index) in group.versions"
              :key="version.id"
              :style="{ '--i': index }"
            >
              <button
                type="button"
                class="ai__item"
                :class="`is-${version.status}`"
                @click="select(version.id)"
              >
                <span class="ai__icon" aria-hidden="true">
                  <i :class="STATUS_ICONS[version.status]"></i>
                </span>
                <span class="ai__main">
                  <span class="ai__name">{{ versionLabel(version) }}</span>
                  <span class="ai__where">
                    {{ scopeLabel(version, locale) }} · {{ localName(version.term) }}
                  </span>
                  <span class="ai__facts">
                    <VersionStatus :status="version.status" small />
                    <span v-if="version.submitted_at">
                      {{
                        t(`${KEY}.approvals.submittedAt`, {
                          when: shortDateTime(version.submitted_at),
                        })
                      }}
                    </span>
                    <span v-if="version.open_comments" class="is-warn">
                      <i class="bi bi-chat-left-dots" aria-hidden="true"></i>
                      {{ version.open_comments }}
                    </span>
                  </span>
                </span>
                <i class="bi bi-chevron-left ai__chev" aria-hidden="true"></i>
              </button>
            </li>
          </ul>
        </section>
      </div>
    </transition>
  </div>

  <DecisionDialog
    :busy="decisions.decision.busy"
    :checking="decisions.decision.checking"
    :checklist="decisions.decision.checklist"
    :error="decisions.decision.error"
    :kind="decisions.decision.kind"
    :open="decisions.decision.open"
    :problems="decisions.decision.problems"
    :replaces="decisions.decision.replaces"
    :scope-clash="decisions.decision.scopeClash"
    :version="decisions.decision.version"
    @close="decisions.close"
    @confirm="decisions.confirm"
  />

  <CompareView
    :error="comparison.error"
    :loading="comparison.loading"
    :open="comparison.open"
    :result="comparison.result"
    @close="comparison.open = false"
    @swap="swapCompare"
  />
</template>

<script setup>
/**
 * Academic affairs' timetable approvals (Phase 6, step 5): the versions
 * waiting for review or publication, then the ones decided lately; one
 * version at a time, its week on the table with the lectures that carry
 * open comments marked, its checklist, its comments (a lecture chosen on the
 * table is what a new comment is pinned to) and its history; compared with
 * the version it would replace; returned, approved or published.
 */
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import TimetableBoard from '@/features/coordinator-schedule/ui/components/board/TimetableBoard.vue'
import {
  LIMITS,
  scopeLabel,
  SOURCE_ICONS,
  STATUS_ICONS,
  versionLabel,
  versionPeople,
} from '@/features/schedule-versions/lib/versions'
import { useTimetableApprovalsPage } from '@/features/schedule-versions/model/composables/useTimetableApprovalsPage'
import ChecklistView from '@/features/schedule-versions/ui/components/ChecklistView.vue'
import CommentsThread from '@/features/schedule-versions/ui/components/CommentsThread.vue'
import CompareView from '@/features/schedule-versions/ui/components/CompareView.vue'
import DecisionDialog from '@/features/schedule-versions/ui/components/DecisionDialog.vue'
import VersionHistory from '@/features/schedule-versions/ui/components/VersionHistory.vue'
import VersionStatus from '@/features/schedule-versions/ui/components/VersionStatus.vue'
import { localName } from '@/lib/names'
import { shortDateTime } from '@/lib/formats'

const { t, locale } = useI18n()
const tabsEl = ref(null)
const threadRef = ref(null)

const {
  KEY,
  loading,
  loadError,
  groups,
  stats,
  currentUserId,
  reload,
  current,
  select,
  deselect,
  setTab,
  runCheck,
  comments,
  grid,
  days,
  placement,
  labIds,
  noteCounts,
  selectedLectureId,
  selectedLecture,
  selectLecture,
  replaced,
  comparison,
  compareWithInForce,
  swapCompare,
  decisions,
  decide,
} = useTimetableApprovalsPage()

const statCells = computed(() => [
  {
    key: 'submitted',
    icon: 'bi bi-inbox',
    label: t(`${KEY}.approvals.stats.submitted`),
    value: stats.value.submitted,
    tone: stats.value.submitted ? 'warn' : '',
  },
  {
    key: 'approved',
    icon: 'bi bi-patch-check',
    label: t(`${KEY}.approvals.stats.approved`),
    value: stats.value.approved,
  },
  {
    key: 'recent',
    icon: 'bi bi-clock-history',
    label: t(`${KEY}.approvals.stats.recent`),
    value: stats.value.recent,
  },
])

const tabs = computed(() => [
  {
    id: 'checklist',
    icon: 'bi bi-clipboard-check',
    problem: current.version?.check_ok === false,
  },
  { id: 'comments', icon: 'bi bi-chat-left-text', count: current.version?.open_comments || 0 },
  { id: 'history', icon: 'bi bi-clock-history' },
])

/** Who sent it, and when: the last step that brought it here. */
const submittedLine = computed(() => {
  const steps = versionPeople(current.version, locale.value)
  const last = steps[steps.length - 1]
  if (!last) return ''
  return [t(`${KEY}.people.${last.key}`), last.name, last.at].filter(Boolean).join(' · ')
})

const publishNote = computed(() => {
  const version = current.version
  if (!version || ['published', 'archived', 'returned'].includes(version.status)) return null
  if (version.scope_clash) {
    return { tone: 'bad', icon: 'bi bi-sign-stop', text: t(`${KEY}.panel.scopeClash`) }
  }
  const names = (version.replaces ?? []).map((item) => versionLabel(item))
  return names.length
    ? {
        tone: 'info',
        icon: 'bi bi-arrow-left-right',
        text: t(`${KEY}.panel.replaces`, {
          names: names.join(locale.value === 'ar' ? '، ' : ', '),
        }),
      }
    : { tone: 'info', icon: 'bi bi-stars', text: t(`${KEY}.panel.replacesNothing`) }
})

async function addComment(payload) {
  if (await comments.add(payload)) threadRef.value?.clear()
}

/** The comment written under the week, pinned to the lecture chosen there. */
const quick = ref('')
const quickEl = ref(null)

async function quickComment() {
  const body = quick.value.trim()
  if (!body || !selectedLecture.value || comments.busy.value) return
  if (await comments.add({ body, lectureId: selectedLecture.value.id })) quick.value = ''
}

// A lecture chosen on the table is what the box under it is about; its text starts afresh.
watch(selectedLectureId, (id) => {
  quick.value = ''
  if (id) nextTick(() => quickEl.value?.focus({ preventScroll: true }))
})

/** A pinned comment's lecture, chosen on the table and brought into view. */
function focusLecture(lectureId) {
  selectedLectureId.value = lectureId
  nextTick(() => {
    document
      .querySelector(`[data-sid="${CSS.escape(lectureId)}"]`)
      ?.scrollIntoView({ block: 'center', behavior: 'smooth' })
  })
}

async function onTabKey(event) {
  const ids = tabs.value.map((item) => item.id)
  const at = ids.indexOf(current.tab)
  const rtl = getComputedStyle(tabsEl.value).direction === 'rtl'
  let next = null
  if (event.key === (rtl ? 'ArrowLeft' : 'ArrowRight')) next = (at + 1) % ids.length
  else if (event.key === (rtl ? 'ArrowRight' : 'ArrowLeft'))
    next = (at - 1 + ids.length) % ids.length
  else if (event.key === 'Home') next = 0
  else if (event.key === 'End') next = ids.length - 1
  if (next === null) return
  event.preventDefault()
  await setTab(ids[next])
  await nextTick()
  tabsEl.value?.querySelectorAll('[role="tab"]')[next]?.focus()
}
</script>

<style scoped>
.ap {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

/* ---- Hero ------------------------------------------------------------------------------ */

.ah {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #f0fdfa, #ede9fe 60%, #e0e7ff);
  box-shadow: var(--ot-shadow-sm);
}

.ah__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.ah__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(8px);
}

.ah__orb--a {
  inset-block-start: -120px;
  inset-inline-end: -30px;
  width: 280px;
  height: 280px;
  background: radial-gradient(circle at 35% 35%, rgba(13, 148, 136, 0.2), transparent 70%);
  animation: ot-drift 17s var(--ot-ease-in-out) infinite;
}

.ah__orb--b {
  inset-block-end: -140px;
  inset-inline-start: 25%;
  width: 240px;
  height: 240px;
  background: radial-gradient(circle at 60% 40%, rgba(124, 58, 237, 0.14), transparent 70%);
  animation: ot-drift 21s var(--ot-ease-in-out) infinite reverse;
}

/* A seal, pressed and lifted, behind the title. */
.ah__stamp {
  position: absolute;
  inset-block-start: 18px;
  inset-inline-end: 260px;
  display: grid;
  place-items: center;
  width: 62px;
  height: 62px;
  border: 2px dashed rgba(13, 148, 136, 0.45);
  border-radius: 50%;
  color: rgba(13, 148, 136, 0.55);
  font-size: 26px;
  transform: rotate(-12deg);
  animation: stamp 5.5s var(--ot-ease-in-out) infinite;
}

@keyframes stamp {
  0%,
  70%,
  100% {
    transform: rotate(-12deg) scale(1);
  }
  80% {
    transform: rotate(-12deg) scale(0.86);
  }
}

.ah__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 18px;
  padding: 22px 26px;
}

.ah__badge {
  flex: none;
  display: grid;
  place-items: center;
  width: 64px;
  height: 64px;
  border-radius: 20px;
  background: linear-gradient(135deg, #2dd4bf, #6d28d9);
  color: #fff;
  font-size: 26px;
  box-shadow: 0 10px 24px -12px rgba(109, 40, 217, 0.7);
}

.ah__text {
  flex: 1;
  min-width: 0;
}

.ah__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 700;
  color: #2e1065;
  letter-spacing: var(--ot-track-tight);
}

.ah__subtitle {
  margin: 5px 0 0;
  max-width: 76ch;
  font-size: var(--ot-t-sm);
  color: #5b21b6;
  line-height: var(--ot-lh-base);
}

.ah__actions {
  flex: none;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.ah__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #6d28d9 14%, transparent);
  background: color-mix(in srgb, #6d28d9 14%, transparent);
}

.stat {
  min-width: 0;
  padding: 13px 20px;
  background: color-mix(in srgb, #f5f3ff 86%, transparent);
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
  color: #6d28d9;
}

.stat__value {
  margin: 3px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: #2e1065;
  font-variant-numeric: tabular-nums;
}

.stat__value--warn {
  color: #92400e;
}

@media (max-width: 1100px) {
  .ah__stamp {
    display: none;
  }
}

@media (max-width: 900px) {
  .ah__body {
    flex-wrap: wrap;
  }

  .ah__actions {
    width: 100%;
  }
}

@media (max-width: 560px) {
  .ah__body {
    padding: 18px;
  }

  .ah__badge {
    width: 52px;
    height: 52px;
    border-radius: 16px;
    font-size: 21px;
  }

  .ah__stamp {
    display: none;
  }

  .ah__actions > * {
    flex: 1 1 auto;
  }

  .stat {
    padding: 11px 12px;
  }
}

/* ---- The inbox ------------------------------------------------------------------------- */

.ai {
  display: grid;
  gap: 18px;
}

.ai__group {
  display: grid;
  gap: 10px;
}

.ai__title {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: var(--ot-text);
}

.ai__title i {
  color: #6d28d9;
}

.ai__count {
  min-width: 24px;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #7c3aed 12%, transparent);
  font-size: var(--ot-t-xs);
  text-align: center;
  color: #6d28d9;
}

.ai__list {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 340px), 1fr));
  gap: 10px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.ai__list li {
  animation: ot-settle 420ms var(--ot-ease-out) both;
  animation-delay: calc(var(--i) * 50ms);
}

.ai__item {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  padding: 14px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  font: inherit;
  text-align: start;
  color: var(--ot-text);
  cursor: pointer;
  transition:
    transform var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease);
}

.ai__item:hover {
  transform: translateY(-2px);
  border-color: color-mix(in srgb, #7c3aed 35%, transparent);
  box-shadow: var(--ot-shadow-md);
}

.ai__item:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.ai__icon {
  flex: none;
  display: grid;
  place-items: center;
  width: 42px;
  height: 42px;
  border-radius: 13px;
  background: color-mix(in srgb, var(--ot-amber) 16%, var(--ot-surface));
  color: #b45309;
  font-size: 18px;
}

.ai__item.is-approved .ai__icon {
  background: color-mix(in srgb, #0d9488 14%, var(--ot-surface));
  color: #0f766e;
}

.ai__item.is-returned .ai__icon {
  background: color-mix(in srgb, #e11d48 12%, var(--ot-surface));
  color: #be123c;
}

.ai__item.is-published .ai__icon {
  background: color-mix(in srgb, var(--ot-emerald) 14%, var(--ot-surface));
  color: #047857;
}

.ai__main {
  display: grid;
  gap: 3px;
  flex: 1;
  min-width: 0;
}

.ai__name {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  overflow-wrap: anywhere;
}

.ai__where {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  overflow-wrap: anywhere;
}

.ai__facts {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 4px 10px;
  margin-top: 3px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.ai__facts .is-warn {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  color: #b45309;
}

.ai__chev {
  flex: none;
  color: var(--ot-text-faint);
}

html[dir='ltr'] .ai__chev {
  transform: scaleX(-1);
}

/* ---- One version ------------------------------------------------------------------------- */

.aw {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.aw__bar {
  display: flex;
}

.aw__back {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  height: 36px;
  padding: 0 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.aw__back:hover {
  border-color: color-mix(in srgb, #7c3aed 40%, transparent);
  color: #6d28d9;
}

.aw__back:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

html[dir='ltr'] .aw__back-icon {
  transform: scaleX(-1);
}

.aw__back-count {
  min-width: 20px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-amber) 20%, transparent);
  font-size: var(--ot-t-2xs);
  text-align: center;
  color: #92400e;
}

.aw__head {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  gap: 12px 18px;
  padding: 18px 20px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
}

.aw__head::before {
  content: '';
  position: absolute;
  inset-block: 0;
  inset-inline-start: 0;
  width: 5px;
  background: #f59e0b;
}

.aw__head.is-approved::before {
  background: #0d9488;
}

.aw__head.is-returned::before {
  background: #e11d48;
}

.aw__head.is-published::before {
  background: #10b981;
}

.aw__titles {
  display: grid;
  gap: 5px;
  min-width: 0;
}

.aw__eyebrow {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #6d28d9;
  overflow-wrap: anywhere;
}

.aw__title {
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.aw__no {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.aw__chips {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px 8px;
}

.aw__chip {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 26px;
  padding: 0 10px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.aw__chip.is-force {
  background: color-mix(in srgb, var(--ot-emerald) 15%, transparent);
  color: #047857;
}

.aw__meta {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.aw__decide {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  justify-content: flex-end;
  gap: 8px;
}

.aw__notes,
.aw__publish {
  grid-column: 1 / -1;
  display: flex;
  align-items: flex-start;
  gap: 9px;
  margin: 0;
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
}

.aw__notes {
  background: var(--ot-surface-2);
  color: var(--ot-text);
  white-space: pre-wrap;
  overflow-wrap: anywhere;
}

.aw__publish.is-info {
  background: color-mix(in srgb, #6366f1 9%, var(--ot-surface));
  color: #3730a3;
  font-weight: 600;
}

.aw__publish.is-bad {
  background: #fff1f2;
  color: #9f1239;
  font-weight: 600;
}

.aw__body {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
  align-items: start;
}

/* Beside the week only where the whole week still fits next to it. */
@media (min-width: 1680px) {
  .aw__body {
    grid-template-columns: minmax(0, 1fr) minmax(340px, 400px);
  }

  .aw__side {
    position: sticky;
    inset-block-start: 12px;
    max-height: calc(100vh - 24px);
    overflow-y: auto;
    overscroll-behavior: contain;
  }

  .aw__quick {
    display: none;
  }
}

.aw__quick {
  position: sticky;
  inset-block-end: 12px;
  z-index: 6;
  display: grid;
  gap: 8px;
  padding: 12px 14px;
  border: 1px solid color-mix(in srgb, #7c3aed 35%, transparent);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, #f5f3ff 94%, transparent);
  backdrop-filter: blur(8px);
  box-shadow: var(--ot-shadow-md);
}

.aw__quick-label {
  display: flex;
  align-items: center;
  gap: 7px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #5b21b6;
  overflow-wrap: anywhere;
}

.aw__quick-row {
  display: flex;
  flex-wrap: wrap;
  align-items: flex-start;
  gap: 8px;
}

.aw__quick-input {
  flex: 1 1 260px;
  min-width: 0;
  box-sizing: border-box;
  padding: 8px 11px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 11px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text);
  resize: vertical;
}

.aw__quick-input:focus {
  outline: none;
  border-color: #7c3aed;
  box-shadow: var(--ot-ring);
}

.aw__quick-actions {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

@media (max-width: 560px) {
  .aw__quick-actions {
    width: 100%;
  }

  .aw__quick-actions > * {
    flex: 1 1 auto;
  }
}

.aw__grid,
.aw__side {
  display: grid;
  gap: 12px;
  min-width: 0;
  padding: 16px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.aw__grid-head h3 {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: var(--ot-text);
}

.aw__grid-head p {
  margin: 3px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.aw__empty,
.aw__unplaced {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 12px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.aw__unplaced {
  background: color-mix(in srgb, var(--ot-amber) 10%, var(--ot-surface));
  color: #92400e;
}

.aw__pane {
  display: grid;
  gap: 12px;
}

@media (max-width: 900px) {
  .aw__head {
    grid-template-columns: minmax(0, 1fr);
  }

  .aw__decide {
    justify-content: flex-start;
  }
}

@media (max-width: 560px) {
  .aw__head,
  .aw__grid,
  .aw__side {
    padding: 14px;
  }

  .aw__decide > * {
    flex: 1 1 auto;
  }
}

/* ---- Tabs ----------------------------------------------------------------------------------- */

.tabs {
  display: flex;
  gap: 4px;
  padding: 4px;
  border-radius: 12px;
  background: color-mix(in srgb, #7c3aed 8%, var(--ot-surface));
  overflow-x: auto;
  scrollbar-width: none;
}

.tabs__btn {
  position: relative;
  flex: 1 0 auto;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  height: 34px;
  padding: 0 12px;
  border: none;
  border-radius: 9px;
  background: transparent;
  color: #5b21b6;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
}

.tabs__btn.is-on {
  background: #fff;
  color: #2e1065;
  box-shadow:
    0 1px 2px rgba(46, 16, 101, 0.12),
    0 6px 14px -8px rgba(46, 16, 101, 0.45);
}

.tabs__btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.tabs__count {
  display: inline-grid;
  place-items: center;
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-amber) 22%, transparent);
  color: #92400e;
  font-size: var(--ot-t-2xs);
}

.tabs__flag {
  position: absolute;
  inset-block-start: 5px;
  inset-inline-end: 6px;
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: #e11d48;
}

/* ---- Loading and empty ---------------------------------------------------------------------- */

.skel-stack {
  display: grid;
  gap: 16px;
}

.skel {
  height: 140px;
  border-radius: var(--ot-r-xl);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 25%,
    color-mix(in srgb, var(--ot-surface-3) 55%, #fff) 37%,
    var(--ot-surface-3) 63%
  );
  background-size: 400% 100%;
  animation: ot-sweep 1.5s var(--ot-ease-in-out) infinite;
  animation-delay: calc(var(--i, 0) * 90ms);
}

.skel--grid {
  height: 360px;
}

.oempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
}

.oempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.oempty__icon--brand {
  background: linear-gradient(135deg, #ccfbf1, #ddd6fe);
  color: #6d28d9;
}

.oempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 600;
  color: var(--ot-text);
}

.oempty__text {
  margin: 0 0 6px;
  max-width: 54ch;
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
  .ah__orb,
  .ah__stamp,
  .stat,
  .skel,
  .ai__list li {
    animation: none;
  }

  .ai__item:hover {
    transform: none;
  }
}
</style>
