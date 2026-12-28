<template>
  <div class="tv">
    <!-- Hero -->
    <header class="th">
      <div class="th__cover" aria-hidden="true">
        <span class="th__orb th__orb--a"></span>
        <span class="th__orb th__orb--b"></span>
        <span class="th__stack">
          <span v-for="n in 4" :key="n" :style="{ '--n': n }"></span>
        </span>
      </div>

      <div class="th__body">
        <span class="th__badge" aria-hidden="true"><i class="bi bi-layers-fill"></i></span>
        <div class="th__text">
          <h1 class="th__title">{{ t(`${KEY}.title`) }}</h1>
          <p class="th__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
        </div>

        <div class="th__actions">
          <label v-if="terms.length > 1" class="th__term">
            <span class="ot-visually-hidden">{{ t(`${KEY}.term`) }}</span>
            <i class="bi bi-calendar-range" aria-hidden="true"></i>
            <select
              :value="term?.id ?? ''"
              :aria-label="t(`${KEY}.term`)"
              @change="switchTerm($event.target.value)"
            >
              <option v-for="item in terms" :key="item.id" :value="item.id">
                {{ localName(item) }}
              </option>
            </select>
            <i class="bi bi-chevron-down th__chev" aria-hidden="true"></i>
          </label>
          <AppButton
            v-if="term && versions.length > 1"
            :icon="compareMode ? 'bi bi-x-lg' : 'bi bi-layout-split'"
            @click="compareMode ? cancelCompare() : startCompare()"
          >
            {{ compareMode ? t(`${KEY}.actions.compareCancel`) : t(`${KEY}.actions.compareStart`) }}
          </AppButton>
          <AppButton
            v-if="can.create && !closed"
            icon="bi bi-plus-lg"
            variant="primary"
            @click="askCreate()"
          >
            {{ t(`${KEY}.actions.new`) }}
          </AppButton>
        </div>
      </div>

      <dl v-if="term" class="th__stats">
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

      <section v-else-if="!term" key="noterm" class="oempty">
        <span class="oempty__icon"><i class="bi bi-calendar-x" aria-hidden="true"></i></span>
        <h2 class="oempty__title">{{ t(`${KEY}.empty.noTermTitle`) }}</h2>
        <p class="oempty__text">{{ t(`${KEY}.empty.noTermText`) }}</p>
      </section>

      <div v-else :key="`body-${term.id}`" class="tv__body" :class="{ 'is-busy': turning }">
        <p v-if="closed" class="tv__notice" role="status">
          <i class="bi bi-lock" aria-hidden="true"></i>
          {{ t(`${KEY}.closedNote`) }}
        </p>

        <!-- Comparing: which two, and the button that compares them -->
        <transition name="swap">
          <div v-if="compareMode" class="tv__compare" role="status">
            <i class="bi bi-layout-split" aria-hidden="true"></i>
            <span class="tv__compare-text">
              {{
                pickedVersions.length === 0
                  ? t(`${KEY}.compare.pickHint`)
                  : pickedVersions.length === 1
                    ? t(`${KEY}.compare.pickedOne`, { name: versionLabel(pickedVersions[0]) })
                    : t(`${KEY}.compare.ready`, {
                        a: versionLabel(pickedVersions[0]),
                        b: versionLabel(pickedVersions[1]),
                      })
              }}
            </span>
            <AppButton
              :disabled="pickedVersions.length < 2"
              icon="bi bi-arrow-left-right"
              variant="primary"
              @click="runCompare()"
            >
              {{ t(`${KEY}.actions.compare`) }}
            </AppButton>
          </div>
        </transition>

        <!-- No version yet -->
        <section v-if="!versions.length" class="oempty">
          <span class="oempty__icon oempty__icon--brand">
            <i class="bi bi-layers" aria-hidden="true"></i>
          </span>
          <h2 class="oempty__title">{{ t(`${KEY}.empty.noVersionsTitle`) }}</h2>
          <p class="oempty__text">
            {{ can.create ? t(`${KEY}.empty.noVersionsText`) : t(`${KEY}.empty.noVersionsViewer`) }}
          </p>
          <div v-if="can.create && !closed" class="oempty__actions">
            <AppButton icon="bi bi-plus-lg" variant="primary" @click="askCreate()">
              {{ t(`${KEY}.actions.new`) }}
            </AppButton>
            <AppButton
              v-if="can.build && term.id === boardTermId"
              icon="bi bi-calendar3-week"
              tag="RouterLink"
              :to="{ name: 'coordinator-weekly-schedule', query: { term: term.id } }"
            >
              {{ t(`${KEY}.actions.openBoard`) }}
            </AppButton>
          </div>
        </section>

        <template v-else>
          <div class="obar">
            <div class="obar__chips" role="group" :aria-label="t(`${KEY}.filters.label`)">
              <button
                v-for="option in VERSION_FILTERS"
                :key="option"
                type="button"
                class="chip"
                :class="{ 'is-on': filter === option }"
                :aria-pressed="filter === option ? 'true' : 'false'"
                @click="filter = option"
              >
                {{ t(`${KEY}.filters.${option}`) }}
                <span class="chip__count">{{ filterCounts[option] ?? 0 }}</span>
              </button>
            </div>
          </div>

          <div v-if="shownCount || filter === 'all'" class="tv__groups">
            <section v-for="group in groups" :key="group.key" class="tg">
              <header class="tg__head">
                <span class="tg__icon" aria-hidden="true">
                  <i :class="group.faculty ? 'bi bi-bank' : 'bi bi-buildings'"></i>
                </span>
                <div class="tg__titles">
                  <h2 class="tg__title">{{ group.label }}</h2>
                  <p class="tg__force" :class="{ 'is-none': !group.inForce }">
                    <i
                      :class="group.inForce ? 'bi bi-broadcast-pin' : 'bi bi-dash-circle'"
                      aria-hidden="true"
                    ></i>
                    {{
                      group.inForce
                        ? t(`${KEY}.scopes.inForce`, { name: versionLabel(group.inForce) })
                        : t(`${KEY}.scopes.notPublished`)
                    }}
                  </p>
                </div>
                <AppButton
                  v-if="can.create && !closed && (group.faculty || can.whole)"
                  class="tg__new"
                  icon="bi bi-plus-lg"
                  variant="quiet"
                  @click="askCreate({ facultyId: group.faculty?.id ?? '' })"
                >
                  {{ t(`${KEY}.actions.new`) }}
                </AppButton>
              </header>

              <div v-if="group.versions.length" class="tg__cards">
                <VersionCard
                  v-for="(version, index) in group.versions"
                  :key="version.id"
                  :board-term-id="boardTermId"
                  :can-build="can.build"
                  :can-review="can.review"
                  :compare-mode="compareMode"
                  :index="index"
                  :picked="picked.includes(version.id)"
                  :version="version"
                  @open="openPanel(version.id)"
                  @pick="pick"
                />
              </div>
              <p v-else class="tg__empty">{{ t(`${KEY}.empty.filtered`) }}</p>
            </section>
          </div>
          <div v-else class="onone">
            <i class="bi bi-funnel" aria-hidden="true"></i>
            <p>{{ t(`${KEY}.empty.filtered`) }}</p>
          </div>
        </template>
      </div>
    </transition>
  </div>

  <VersionPanel
    ref="panelRef"
    :board-term-id="boardTermId"
    :busy="panel.busy || (decisions.decision.busy ? decisions.decision.kind : '')"
    :can-build="can.build"
    :can-check="can.check && !closed"
    :can-review="can.review"
    :comment-busy="comments.busy.value"
    :comments="comments.comments.value"
    :comments-loading="comments.loading.value"
    :conflicts="{
      data: conflicts.data.value,
      loading: conflicts.loading.value,
      checking: conflicts.checking.value,
      error: conflicts.error.value,
      ignore: conflicts.ignore,
      restore: conflicts.restore,
    }"
    :current-user-id="currentUserId"
    :error="panel.error"
    :history="panel.history"
    :history-loading="panel.historyLoading"
    :loading="panel.loading"
    :open="panel.open"
    :tab="panel.tab"
    :version="panel.version"
    @action="act"
    @add-comment="addComment"
    @check="runCheck"
    @check-quality="conflicts.load({ again: true })"
    @close="closePanel"
    @focus-lecture="focusLecture"
    @remove-comment="comments.remove"
    @resolve-comment="comments.resolve"
    @retry="loadPanel(panel.id)"
    @retry-quality="conflicts.load({ force: true })"
    @tab="setTab"
  />

  <NewVersionDialog
    :whole-in-force="wholeInForce"
    :allow-whole="can.whole"
    :busy="creating.busy"
    :error="creating.error"
    :faculties="data?.faculties ?? []"
    :open="creating.open"
    :start="creating.start"
    :versions="versions"
    @close="creating.open = false"
    @create="create"
  />

  <RenameDialog
    :busy="renaming.busy"
    :error="renaming.error"
    :open="renaming.open"
    :version="panel.version"
    @close="renaming.open = false"
    @save="rename"
  />

  <AppConfirmDialog
    :cancel-text="t(`${KEY}.actions.cancel`)"
    :confirm-text="t(`${KEY}.deleteDialog.confirm`)"
    :message="t(`${KEY}.deleteDialog.message`)"
    :open="deleting.open"
    :title="t(`${KEY}.deleteDialog.title`, { name: versionTitle(panel.version) })"
    @cancel="deleting.open = false"
    @confirm="remove"
  />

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
 * A term's timetable versions (Phase 6, step 5): every version by scope —
 * the whole institution, then each faculty — with what is in force, each
 * version's status and the steps taken on it; a version's details,
 * checklist, comments and history in a side panel, where the person takes
 * the steps their role allows; a new version, empty or copied; and two
 * versions compared lecture by lecture.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import AppButton from '@/components/common/AppButton.vue'
import AppConfirmDialog from '@/components/common/AppConfirmDialog.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import { versionLabel, versionTitle } from '@/features/schedule-versions/lib/versions'
import {
  useTimetableVersionsPage,
  VERSION_FILTERS,
} from '@/features/schedule-versions/model/composables/useTimetableVersionsPage'
import CompareView from '@/features/schedule-versions/ui/components/CompareView.vue'
import DecisionDialog from '@/features/schedule-versions/ui/components/DecisionDialog.vue'
import NewVersionDialog from '@/features/schedule-versions/ui/components/NewVersionDialog.vue'
import RenameDialog from '@/features/schedule-versions/ui/components/RenameDialog.vue'
import VersionCard from '@/features/schedule-versions/ui/components/VersionCard.vue'
import VersionPanel from '@/features/schedule-versions/ui/components/VersionPanel.vue'
import { localName } from '@/lib/names'

const { t } = useI18n()
const router = useRouter()
const panelRef = ref(null)

const {
  KEY,
  loading,
  turning,
  loadError,
  data,
  term,
  terms,
  closed,
  boardTermId,
  versions,
  wholeInForce,
  can,
  stats,
  filter,
  filterCounts,
  groups,
  shownCount,
  currentUserId,
  reload,
  switchTerm,
  panel,
  openPanel,
  closePanel,
  setTab,
  loadPanel,
  runCheck,
  comments,
  conflicts,
  creating,
  askCreate,
  create,
  renaming,
  rename,
  deleting,
  remove,
  decisions,
  act,
  compareMode,
  picked,
  pickedVersions,
  startCompare,
  cancelCompare,
  pick,
  comparison,
  runCompare,
  swapCompare,
} = useTimetableVersionsPage()

const statCells = computed(() => {
  const s = stats.value
  return [
    { key: 'versions', icon: 'bi bi-layers', label: t(`${KEY}.stats.versions`), value: s.versions },
    {
      key: 'drafts',
      icon: 'bi bi-pencil-square',
      label: t(`${KEY}.stats.drafts`),
      value: s.drafts,
    },
    {
      key: 'waiting',
      icon: 'bi bi-hourglass-split',
      label: t(`${KEY}.stats.waiting`),
      value: s.waiting,
      tone: s.waiting ? 'warn' : '',
    },
    {
      key: 'inForce',
      icon: 'bi bi-broadcast-pin',
      label: t(`${KEY}.stats.inForce`),
      value: s.inForce,
      tone: s.inForce ? 'good' : '',
    },
    {
      key: 'comments',
      icon: 'bi bi-chat-left-dots',
      label: t(`${KEY}.stats.comments`),
      value: s.comments,
      tone: s.comments ? 'warn' : '',
    },
  ]
})

async function addComment(payload) {
  if (await comments.add(payload)) panelRef.value?.clearComment()
}

/** A pinned comment's lecture, found where it can be seen: the board or the approvals page. */
function focusLecture(lectureId) {
  const version = panel.version
  if (!version || !lectureId) return
  if (can.value.review && ['submitted', 'approved'].includes(version.status)) {
    router.push({ name: 'timetable-approvals', query: { version: version.id, lecture: lectureId } })
  } else if (can.value.build && version.semester_id === boardTermId.value) {
    router.push({
      name: 'coordinator-weekly-schedule',
      query: { version: version.id, lecture: lectureId },
    })
  }
}
</script>

<style scoped>
.tv {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

.tv__body {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
  transition: opacity var(--ot-d-fast) var(--ot-ease);
}

.tv__body.is-busy {
  opacity: 0.6;
  pointer-events: none;
}

.tv__notice {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 10px 14px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.tv__compare {
  position: sticky;
  inset-block-start: 8px;
  z-index: 5;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  padding: 10px 14px;
  border: 1px solid color-mix(in srgb, #7c3aed 35%, transparent);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, #f5f3ff 92%, transparent);
  backdrop-filter: blur(8px);
  color: #5b21b6;
  box-shadow: var(--ot-shadow-md);
}

.tv__compare-text {
  flex: 1 1 200px;
  min-width: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  overflow-wrap: anywhere;
}

.tv__groups {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 18px;
}

/* ---- One scope ---------------------------------------------------------------------- */

.tg {
  display: grid;
  gap: 12px;
}

.tg__head {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
}

.tg__icon {
  flex: none;
  display: grid;
  place-items: center;
  width: 40px;
  height: 40px;
  border-radius: 12px;
  background: linear-gradient(135deg, #ede9fe, #ddd6fe);
  color: #6d28d9;
  font-size: 17px;
}

.tg__titles {
  flex: 1 1 200px;
  min-width: 0;
}

.tg__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 700;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.tg__force {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 2px 0 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #047857;
}

.tg__force.is-none {
  color: var(--ot-text-faint);
}

.tg__new :deep(.ot-btn) {
  height: 34px;
}

.tg__cards {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr));
  gap: 12px;
}

.tg__empty {
  margin: 0;
  padding: 16px;
  border: 1px dashed var(--ot-border-strong);
  border-radius: var(--ot-r-lg);
  font-size: var(--ot-t-sm);
  text-align: center;
  color: var(--ot-text-faint);
}

/* ---- Hero ------------------------------------------------------------------------------ */

.th {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #f5f3ff, #ede9fe 55%, #e0e7ff);
  box-shadow: var(--ot-shadow-sm);
}

.th__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.th__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(8px);
}

.th__orb--a {
  inset-block-start: -120px;
  inset-inline-end: -30px;
  width: 280px;
  height: 280px;
  background: radial-gradient(circle at 35% 35%, rgba(124, 58, 237, 0.22), transparent 70%);
  animation: ot-drift 17s var(--ot-ease-in-out) infinite;
}

.th__orb--b {
  inset-block-end: -140px;
  inset-inline-start: 25%;
  width: 240px;
  height: 240px;
  background: radial-gradient(circle at 60% 40%, rgba(16, 185, 129, 0.12), transparent 70%);
  animation: ot-drift 21s var(--ot-ease-in-out) infinite reverse;
}

/* Versions as sheets stacked one on another, behind the title. */
/* Behind the badge, the sheets of a version fanned out. */
.th__stack {
  position: absolute;
  inset-block-start: 30px;
  inset-inline-start: 34px;
  width: 64px;
  height: 52px;
  opacity: 0.5;
}

.th__stack span {
  position: absolute;
  inset: 0;
  border: 1px solid rgba(124, 58, 237, 0.35);
  border-radius: 9px;
  background: rgba(255, 255, 255, 0.6);
  transform: translate(calc(var(--n) * -7px), calc(var(--n) * 6px));
  animation: shuffle 4.8s var(--ot-ease-in-out) infinite;
  animation-delay: calc(var(--n) * 260ms);
}

@keyframes shuffle {
  50% {
    transform: translate(calc(var(--n) * -9px), calc(var(--n) * 4px));
  }
}

.th__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 18px;
  padding: 22px 26px;
}

.th__badge {
  flex: none;
  display: grid;
  place-items: center;
  width: 64px;
  height: 64px;
  border-radius: 20px;
  background: linear-gradient(135deg, #8b5cf6, #6d28d9);
  color: #fff;
  font-size: 26px;
  box-shadow: 0 10px 24px -12px rgba(109, 40, 217, 0.7);
}

.th__text {
  flex: 1;
  min-width: 0;
}

.th__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 700;
  color: #2e1065;
  letter-spacing: var(--ot-track-tight);
}

.th__subtitle {
  margin: 5px 0 0;
  max-width: 76ch;
  font-size: var(--ot-t-sm);
  color: #5b21b6;
  line-height: var(--ot-lh-base);
}

.th__actions {
  flex: none;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: flex-end;
  gap: 8px;
  max-width: 50%;
}

.th__term {
  position: relative;
  display: inline-flex;
  align-items: center;
  height: 40px;
  border: 1px solid color-mix(in srgb, #6d28d9 25%, transparent);
  border-radius: 12px;
  background: color-mix(in srgb, #fff 80%, transparent);
  color: #6d28d9;
}

.th__term > i:first-of-type {
  padding-inline: 12px 6px;
}

.th__term select {
  height: 100%;
  padding-inline-end: 30px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #2e1065;
  appearance: none;
  cursor: pointer;
}

.th__term select:focus-visible {
  outline: none;
}

.th__term:focus-within {
  box-shadow: var(--ot-ring);
}

.th__chev {
  position: absolute;
  inset-inline-end: 11px;
  font-size: 10px;
  pointer-events: none;
}

.th__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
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

.stat__value--good {
  color: #047857;
}

@media (max-width: 1100px) {
  .th__body {
    flex-wrap: wrap;
  }

  .th__actions {
    max-width: none;
    width: 100%;
    justify-content: flex-start;
  }

  .th__stats {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .stat:last-child {
    grid-column: span 2;
  }
}

@media (max-width: 560px) {
  .th__body {
    padding: 18px;
  }

  .th__badge {
    width: 52px;
    height: 52px;
    border-radius: 16px;
    font-size: 21px;
  }

  .th__stack {
    display: none;
  }

  .th__term {
    flex: 1 1 100%;
  }

  .th__term select {
    flex: 1;
    min-width: 0;
  }

  .th__actions > :not(.th__term) {
    flex: 1 1 auto;
  }

  .th__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .stat {
    padding: 11px 14px;
  }

  .stat:last-child {
    grid-column: 1 / -1;
  }
}

/* ---- Filters -------------------------------------------------------------------------------- */

.obar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  padding: 12px 14px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
}

.obar__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 32px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
}

.chip.is-on {
  border-color: color-mix(in srgb, #6d28d9 45%, transparent);
  background: color-mix(in srgb, #8b5cf6 10%, var(--ot-surface));
  color: #6d28d9;
}

.chip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.chip__count {
  min-width: 20px;
  padding: 1px 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-2xs);
  text-align: center;
}

.onone {
  display: grid;
  justify-items: center;
  gap: 8px;
  padding: 36px 18px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
  color: var(--ot-text-muted);
}

.onone p {
  margin: 0;
  font-size: var(--ot-t-sm);
}

/* ---- Loading and empty ---------------------------------------------------------------------- */

.skel-stack {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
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
  animation-delay: calc(var(--i) * 90ms);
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
  background: linear-gradient(135deg, #ede9fe, #ddd6fe);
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

.oempty__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: center;
  gap: 8px;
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
  .th__orb,
  .th__stack span,
  .stat,
  .skel {
    animation: none;
  }
}
</style>
