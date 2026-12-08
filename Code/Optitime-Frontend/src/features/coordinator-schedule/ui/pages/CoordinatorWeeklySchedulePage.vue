<template>
  <AppShell :page-title="t('routes.coordinatorWeeklySchedule')">
    <div class="ws">
      <!-- ================= Hero ================= -->
      <header class="hero">
        <div class="hero__cover" aria-hidden="true">
          <span class="hero__orb hero__orb--a"></span>
          <span class="hero__orb hero__orb--b"></span>
          <span class="hero__orb hero__orb--c"></span>
          <span class="hero__grid"></span>
        </div>

        <div class="hero__body">
          <div class="hero__ring">
            <HealthRing
              :empty="!stats.sessions"
              :label="t('pages.coordinatorWeeklySchedule.hero.health')"
              :value="stats.conflictFree"
            />
          </div>

          <div class="hero__text">
            <span class="hero__eyebrow">
              <i class="bi bi-calendar3-week" aria-hidden="true"></i>
              {{ t('pages.coordinatorWeeklySchedule.hero.eyebrow') }}
              <span aria-hidden="true">·</span>
              {{ activeSemester?.name || t('pages.coordinatorWeeklySchedule.hero.noSemester') }}
            </span>
            <h1 class="hero__title">{{ t('pages.coordinatorWeeklySchedule.title') }}</h1>
            <div class="hero__chips">
              <span class="chip" :class="`chip--${statusKey}`">
                <span class="chip__dot" aria-hidden="true"></span>
                {{ t(`pages.coordinatorWeeklySchedule.hero.status.${statusKey}`) }}
              </span>
              <transition name="swap" mode="out-in">
                <span v-if="hasUnsavedChanges" key="unsaved" class="chip chip--unsaved">
                  <i class="bi bi-pencil-fill" aria-hidden="true"></i>
                  {{ t('pages.coordinatorWeeklySchedule.hero.unsaved') }}
                </span>
                <span v-else-if="initialized" key="saved" class="chip chip--saved">
                  <i class="bi bi-cloud-check-fill" aria-hidden="true"></i>
                  {{ t('pages.coordinatorWeeklySchedule.hero.saved') }}
                </span>
              </transition>
              <span class="hero__hint">{{
                t('pages.coordinatorWeeklySchedule.hero.draftHint')
              }}</span>
            </div>
          </div>

          <div class="hero__actions">
            <div
              class="hist"
              role="group"
              :aria-label="`${t('pages.coordinatorWeeklySchedule.actions.undo')} / ${t('pages.coordinatorWeeklySchedule.actions.redo')}`"
            >
              <button
                type="button"
                class="hist__btn"
                :disabled="!editable || !history.canUndo.value"
                :title="`${t('pages.coordinatorWeeklySchedule.actions.undo')} (Ctrl+Z)`"
                :aria-label="t('pages.coordinatorWeeklySchedule.actions.undo')"
                @click="undo"
              >
                <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
              </button>
              <button
                type="button"
                class="hist__btn"
                :disabled="!editable || !history.canRedo.value"
                :title="`${t('pages.coordinatorWeeklySchedule.actions.redo')} (Ctrl+Shift+Z)`"
                :aria-label="t('pages.coordinatorWeeklySchedule.actions.redo')"
                @click="redo"
              >
                <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
              </button>
            </div>
            <AppActionButton
              v-if="canUpdate"
              :disabled="!editable || !hasUnsavedChanges"
              icon="bi bi-cloud-arrow-up"
              :loading="saving"
              :variant="hasUnsavedChanges ? 'primary' : 'ghost'"
              @click="save"
            >
              {{
                saving
                  ? t('pages.coordinatorWeeklySchedule.actions.saving')
                  : t('pages.coordinatorWeeklySchedule.actions.save')
              }}
            </AppActionButton>
            <AppActionButton
              v-if="canPublish"
              :disabled="!editable || !editableDraft.sessions.length"
              icon="bi bi-send"
              @click="openPublish('draft')"
            >
              {{ t('pages.coordinatorWeeklySchedule.actions.publish') }}
            </AppActionButton>
          </div>
        </div>

        <dl class="hero__stats">
          <div
            v-for="(stat, index) in heroStats"
            :key="stat.key"
            class="stat"
            :style="{ '--s': index }"
          >
            <dt class="stat__label">
              <i :class="stat.icon" aria-hidden="true"></i>
              {{ stat.label }}
            </dt>
            <dd class="stat__value" :class="stat.tone ? `is-${stat.tone}` : ''">
              <AppCountUp :delay="index * 80" :value="stat.value" />
              <small v-if="stat.suffix">{{ stat.suffix }}</small>
            </dd>
          </div>
        </dl>
      </header>

      <!-- ====== Seats: a fact about the courses, not a clash on this board ====== -->
      <transition name="swap">
        <div v-if="seatNote" class="seats">
          <i class="bi bi-people-fill seats__icon" aria-hidden="true"></i>
          <div class="seats__text">
            <strong>{{
              t('pages.coordinatorWeeklySchedule.seats.title', { count: seatNote.courses })
            }}</strong>
            <span>
              {{ t('pages.coordinatorWeeklySchedule.seats.text', { count: seatNote.students }) }}
              <template v-if="seatNote.openYears">
                {{
                  t('pages.coordinatorWeeklySchedule.seats.yearHint', {
                    count: seatNote.openYears,
                  })
                }}
              </template>
            </span>
            <span class="seats__examples" dir="ltr">{{ seatNote.examples }}</span>
          </div>
          <RouterLink v-if="canSeeCourses" class="seats__link" :to="{ name: 'courses-management' }">
            <i class="bi bi-journals" aria-hidden="true"></i>
            {{ t('pages.coordinatorWeeklySchedule.seats.review') }}
          </RouterLink>
          <button
            type="button"
            class="seats__close"
            :aria-label="t('pages.coordinatorWeeklySchedule.seats.dismiss')"
            @click="seatsDismissed = true"
          >
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </div>
      </transition>

      <!-- ================= Generation studio ================= -->
      <section
        ref="studioEl"
        class="studio"
        :class="{ 'is-busy': generating, 'is-shut': !studioOpen }"
      >
        <!-- Once a week exists this folds away: the timetable is what the page
             is for, and it should not sit below a screenful of controls. -->
        <button
          type="button"
          class="studio__head"
          :aria-expanded="studioOpen ? 'true' : 'false'"
          @click="studioOpen = !studioOpen"
        >
          <span class="studio__icon" aria-hidden="true"><i class="bi bi-cpu"></i></span>
          <div>
            <h2 class="studio__title">{{ t('pages.coordinatorWeeklySchedule.studio.title') }}</h2>
            <p class="studio__subtitle">
              {{ t('pages.coordinatorWeeklySchedule.studio.subtitle') }}
            </p>
          </div>
          <i
            class="studio__chev"
            :class="studioOpen ? 'bi bi-chevron-up' : 'bi bi-chevron-down'"
            aria-hidden="true"
          ></i>
        </button>

        <div v-show="studioOpen" class="studio__grid">
          <!-- display: contents keeps the cards in the grid while grouping them for assistive tech -->
          <div
            class="studio__algos"
            role="radiogroup"
            :aria-label="t('pages.coordinatorWeeklySchedule.sections.generation')"
          >
            <AlgorithmCard
              :best-for="t('pages.coordinatorWeeklySchedule.studio.geneticBest')"
              :best-for-label="t('pages.coordinatorWeeklySchedule.studio.bestFor')"
              :description="t('pages.coordinatorWeeklySchedule.algorithms.geneticDescription')"
              :disabled="generating"
              :selected="selectedAlgorithm === 'genetic'"
              :title="t('pages.coordinatorWeeklySchedule.algorithms.genetic')"
              value="genetic"
              @select="selectedAlgorithm = $event"
            />
            <AlgorithmCard
              :best-for="t('pages.coordinatorWeeklySchedule.studio.backtrackingBest')"
              :best-for-label="t('pages.coordinatorWeeklySchedule.studio.bestFor')"
              :description="t('pages.coordinatorWeeklySchedule.algorithms.backtrackingDescription')"
              :disabled="generating"
              :selected="selectedAlgorithm === 'backtracking'"
              :title="t('pages.coordinatorWeeklySchedule.algorithms.backtracking')"
              value="backtracking"
              @select="selectedAlgorithm = $event"
            />
          </div>

          <div v-if="canScopeByFaculty || canScopeByDepartment" class="scope">
            <label class="scope__label" for="gen-scope">
              <i class="bi bi-diagram-3" aria-hidden="true"></i>
              {{ t('pages.coordinatorWeeklySchedule.scope.label') }}
            </label>

            <div class="scope__row">
              <div v-if="canScopeByFaculty" class="scope__field">
                <select
                  id="gen-scope"
                  v-model="scopeFacultyId"
                  class="scope__select"
                  :disabled="generating"
                >
                  <option value="">{{ t('pages.coordinatorWeeklySchedule.scope.all') }}</option>
                  <option v-for="faculty in faculties" :key="faculty.id" :value="faculty.id">
                    {{ facultyName(faculty) }}
                  </option>
                </select>
                <i class="bi bi-chevron-down scope__chev" aria-hidden="true"></i>
              </div>

              <!-- One department of that college, which is the week a
                   department head asks for. -->
              <div v-if="canScopeByDepartment" class="scope__field">
                <select
                  id="gen-scope-department"
                  v-model="scopeDepartmentId"
                  class="scope__select"
                  :aria-label="t('pages.coordinatorWeeklySchedule.scope.department')"
                  :disabled="generating"
                >
                  <option value="">
                    {{ t('pages.coordinatorWeeklySchedule.scope.allDepartments') }}
                  </option>
                  <option
                    v-for="department in departments"
                    :key="department.id"
                    :value="department.id"
                  >
                    {{ facultyName(department) }}
                  </option>
                </select>
                <i class="bi bi-chevron-down scope__chev" aria-hidden="true"></i>
              </div>
            </div>

            <p class="scope__hint">
              {{ scopeHint }}
            </p>
          </div>

          <div class="launch">
            <button
              type="button"
              class="launch__btn"
              :disabled="!canRunGeneration"
              @click="runGenerate"
            >
              <span class="launch__halo" aria-hidden="true"></span>
              <span class="launch__face">
                <i
                  :class="generating ? 'bi bi-hourglass-split launch__spin' : 'bi bi-magic'"
                  aria-hidden="true"
                ></i>
                {{
                  generating
                    ? t('pages.coordinatorWeeklySchedule.actions.generating')
                    : t('pages.coordinatorWeeklySchedule.actions.generate')
                }}
              </span>
            </button>
            <p class="launch__note">
              <i class="bi bi-info-circle" aria-hidden="true"></i>
              {{
                canGenerate
                  ? t('pages.coordinatorWeeklySchedule.studio.basedOnDraft')
                  : t('pages.coordinatorWeeklySchedule.studio.noPermission')
              }}
            </p>
            <transition name="swap">
              <p v-if="failureMessage && !generating" class="launch__fail" role="alert">
                <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
                {{ failureMessage }}
              </p>
            </transition>
          </div>
        </div>
      </section>

      <!-- ================= Review of a generated schedule ================= -->
      <transition name="swap">
        <ReviewBanner
          v-if="reviewing"
          v-model:showing="showing"
          :busy="generating && !generation.active"
          :can-publish="canPublish"
          :metrics="reviewMetrics"
          :publishable="!generatedAnalysis?.errors.length"
          @discard="discardGenerated"
          @publish="openPublish('generated')"
        />
      </transition>

      <!-- ================= Board ================= -->
      <section ref="boardEl" class="board">
        <div class="tools">
          <label class="tools__search">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input
              ref="searchEl"
              v-model="query"
              type="search"
              :placeholder="t('pages.coordinatorWeeklySchedule.toolbar.search')"
            />
            <kbd aria-hidden="true">/</kbd>
          </label>

          <label class="tools__select">
            <i class="bi bi-person-video3" aria-hidden="true"></i>
            <select
              v-model="instructorFilter"
              :aria-label="t('pages.coordinatorWeeklySchedule.toolbar.instructor')"
            >
              <option value="">
                {{ t('pages.coordinatorWeeklySchedule.toolbar.allInstructors') }}
              </option>
              <option v-for="option in instructorOptions" :key="option.id" :value="option.id">
                {{ option.name }}
              </option>
            </select>
          </label>

          <label class="tools__select">
            <i class="bi bi-door-open" aria-hidden="true"></i>
            <select
              v-model="roomFilter"
              :aria-label="t('pages.coordinatorWeeklySchedule.toolbar.room')"
            >
              <option value="">{{ t('pages.coordinatorWeeklySchedule.toolbar.allRooms') }}</option>
              <option v-for="option in roomOptions" :key="option.id" :value="option.id">
                {{ option.name }}
              </option>
            </select>
          </label>

          <button
            type="button"
            class="toggle toggle--danger"
            :class="{ 'is-on': conflictsOnly }"
            :aria-pressed="conflictsOnly ? 'true' : 'false'"
            @click="conflictsOnly = !conflictsOnly"
          >
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            {{ t('pages.coordinatorWeeklySchedule.toolbar.conflictsOnly') }}
            <span class="toggle__count">{{ stats.conflicted }}</span>
          </button>

          <span class="tools__spacer"></span>

          <transition name="swap">
            <span v-if="highlightIds" class="tools__match">
              {{
                t('pages.coordinatorWeeklySchedule.toolbar.matching', { count: highlightIds.size })
              }}
              <button type="button" class="tools__clear" @click="clearLens">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
                {{ t('pages.coordinatorWeeklySchedule.actions.clearFilters') }}
              </button>
            </span>
          </transition>

          <div
            class="views"
            role="group"
            :aria-label="t('pages.coordinatorWeeklySchedule.toolbar.view')"
          >
            <button
              type="button"
              class="views__btn"
              :class="{ 'is-on': heatmap }"
              :aria-pressed="heatmap ? 'true' : 'false'"
              :title="t('pages.coordinatorWeeklySchedule.toolbar.heatmap')"
              @click="heatmap = !heatmap"
            >
              <i class="bi bi-fire" aria-hidden="true"></i>
              <span>{{ t('pages.coordinatorWeeklySchedule.toolbar.heatmap') }}</span>
            </button>
            <button
              type="button"
              class="views__btn"
              :class="{ 'is-on': compact }"
              :aria-pressed="compact ? 'true' : 'false'"
              :title="t('pages.coordinatorWeeklySchedule.toolbar.compact')"
              @click="compact = !compact"
            >
              <i class="bi bi-arrows-collapse" aria-hidden="true"></i>
              <span>{{ t('pages.coordinatorWeeklySchedule.toolbar.compact') }}</span>
            </button>
            <button
              v-if="editable"
              type="button"
              class="views__btn"
              :class="{ 'is-on': buildingByHand }"
              :aria-pressed="buildingByHand ? 'true' : 'false'"
              :title="t('pages.coordinatorWeeklySchedule.addLecture.byHandHint')"
              @click="buildingByHand = !buildingByHand"
            >
              <i class="bi bi-pencil-square" aria-hidden="true"></i>
              <span>{{ t('pages.coordinatorWeeklySchedule.addLecture.byHand') }}</span>
            </button>
            <button
              v-if="editable && buildingByHand && shownSessions.length"
              type="button"
              class="views__btn views__btn--warn"
              :title="t('pages.coordinatorWeeklySchedule.addLecture.clearHint')"
              @click="clearBoard"
            >
              <i class="bi bi-eraser" aria-hidden="true"></i>
              <span>{{ t('pages.coordinatorWeeklySchedule.addLecture.clear') }}</span>
            </button>
          </div>
        </div>

        <!-- Checks that could not be run, because what they compare against
             never arrived. Said plainly rather than passed over in silence. -->
        <transition name="swap">
          <div v-if="referenceGaps.length" class="gaps" role="status">
            <span class="gaps__title">
              <i class="bi bi-cloud-slash" aria-hidden="true"></i>
              {{ t('pages.coordinatorWeeklySchedule.gaps.title') }}
            </span>
            <p class="gaps__body">{{ t('pages.coordinatorWeeklySchedule.gaps.body') }}</p>
            <ul class="gaps__list">
              <li v-for="gap in referenceGaps" :key="gap">
                {{ t(`pages.coordinatorWeeklySchedule.gaps.${gap}`) }}
              </li>
            </ul>
          </div>
        </transition>

        <!-- Lectures the grid cannot hold, which would otherwise just vanish -->
        <transition name="swap">
          <div v-if="strandedSessions > 0" class="stranded" role="status">
            <i class="bi bi-rulers" aria-hidden="true"></i>
            <span class="stranded__text">
              <strong>{{
                t('pages.coordinatorWeeklySchedule.stranded.title', { count: strandedSessions })
              }}</strong>
              <span>{{ t('pages.coordinatorWeeklySchedule.stranded.text') }}</span>
            </span>
          </div>
        </transition>

        <!-- Issues to resolve -->
        <transition name="swap">
          <div v-if="issues.length" class="issues">
            <span class="issues__title">
              <i class="bi bi-shield-exclamation" aria-hidden="true"></i>
              {{ t('pages.coordinatorWeeklySchedule.issues.title') }}
            </span>
            <span v-for="issue in issues" :key="issue.code" class="issue">
              <i :class="issue.icon" aria-hidden="true"></i>
              {{ t(`pages.coordinatorWeeklySchedule.issues.${issue.code}`) }}
              <b>{{ issue.count }}</b>
            </span>
            <button
              v-if="!conflictsOnly"
              type="button"
              class="issues__show"
              @click="conflictsOnly = true"
            >
              <i class="bi bi-bullseye" aria-hidden="true"></i>
              {{ t('pages.coordinatorWeeklySchedule.issues.show') }}
            </button>
            <button
              v-if="editable"
              type="button"
              class="issues__fix"
              :disabled="repairing"
              :title="t('pages.coordinatorWeeklySchedule.issues.fixHint')"
              @click="fixIssues"
            >
              <i class="bi bi-magic" aria-hidden="true"></i>
              {{ t('pages.coordinatorWeeklySchedule.issues.fix') }}
            </button>
          </div>
        </transition>

        <!-- One table for reading, adjusting and building the week: days across
             the top, the times lectures actually run down the side, two-hour
             lectures before three-hour ones. -->
        <ScheduleTable
          ref="tableRef"
          :building="buildingByHand && editable"
          :compact="compact"
          :conflict-ids="conflictSet"
          :days="days"
          :fresh-ids="freshIds"
          :fresh-label="t('pages.coordinatorWeeklySchedule.review.newBadge')"
          :heatmap="heatmap"
          :highlight-ids="highlightIds"
          :lab-ids="labIds"
          :lab-label="t('pages.coordinatorWeeklySchedule.board.lab')"
          :movable="movable"
          :predict="predictFor"
          :remove-label="t('pages.coordinatorWeeklySchedule.addLecture.remove')"
          :selected-id="selectedId"
          :sessions="shownSessions"
          @add="openAddLecture"
          @move="applyMove"
          @remove="dropLecture"
          @select="selectSession"
        >
          <transition name="fade">
            <SolverOverlay
              v-if="generating && generation.active"
              :algorithm="generation.algorithm || selectedAlgorithm"
              :cols="days.length"
              :progress="Number(generation.progress) || 0"
              :rows="timeSlots.length"
              :queue-position="Number(generation.queuePosition) || 0"
              :started-at="activeJob?.startedAt || generationStartedAt"
              :status="generation.status"
            />
            <div v-else-if="!initialized" class="board-loading" role="status">
              <span class="board-loading__spinner" aria-hidden="true"></span>
              {{ t('pages.coordinatorWeeklySchedule.board.loading') }}
            </div>
            <!-- Not while the week is being laid out by hand: it would cover
                 the very table a lecture is being added to. -->
            <BoardEmpty
              v-else-if="!shownSessions.length && !buildingByHand"
              :can-generate="canRunGeneration"
              @generate="runGenerate"
            />
          </transition>
        </ScheduleTable>

        <p class="board__foot" :class="{ 'is-building': buildingByHand && !reviewing }">
          <i
            :class="
              reviewing ? 'bi bi-eye' : buildingByHand ? 'bi bi-pencil-square' : 'bi bi-hand-index'
            "
            aria-hidden="true"
          ></i>
          {{
            reviewing
              ? t('pages.coordinatorWeeklySchedule.board.table.reviewHint')
              : buildingByHand
                ? t('pages.coordinatorWeeklySchedule.addLecture.byHandHint')
                : t('pages.coordinatorWeeklySchedule.board.table.hint')
          }}
        </p>
      </section>
    </div>

    <SessionInspector
      :clashes="inspectorClashes"
      :days="days"
      :details="inspectorDetails"
      :editable="movable"
      :in-conflict="Boolean(selectedSession) && conflictSet.has(selectedSession.id)"
      :predict="predictMove"
      :session="selectedSession"
      :slots="timeSlots"
      :students="selectedSession ? getLectureStudents(selectedSession) : []"
      @close="selectedId = ''"
      @focus="focusOn"
      @move="moveSelected"
    />

    <AddLectureDialog
      :courses="offeredCourses"
      :day-windows="dayWindows"
      :days="days"
      :instructors="allInstructors"
      :slots="timeSlots"
      :open="addOpen"
      :rooms="allRooms"
      :sessions="shownSessions"
      :step-minutes="stepMinutes"
      :default-minutes="defaultMeetingMinutes"
      :target="addSlot"
      @cancel="addOpen = false"
      @place="placeLecture"
    />

    <PublishDialog
      :blocked="publishBlocked"
      :conflicts="publishHasConflicts"
      :busy="publishBusy"
      :notes="publishNotes"
      :open="publishOpen"
      :problem="publishProblem"
      :stats="publishStats"
      @cancel="publishOpen = false"
      @confirm="confirmPublish"
    />
  </AppShell>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { onBeforeRouteLeave } from 'vue-router'
import { useToast } from 'vue-toastification'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppShell from '@/components/layout/AppShell.vue'
import {
  cellKey,
  changedPlacements,
  clashesFor,
  courseHue,
  dayName,
  predictDrops,
  summarizeIssues,
} from '@/features/coordinator-schedule/lib/scheduleBoard'
import { useCoordinatorWeeklySchedulePage } from '@/features/coordinator-schedule/model/composables/useCoordinatorWeeklySchedulePage'
import { useScheduleHistory } from '@/features/coordinator-schedule/model/composables/useScheduleHistory'
import AddLectureDialog from '@/features/coordinator-schedule/ui/components/AddLectureDialog.vue'
import AlgorithmCard from '@/features/coordinator-schedule/ui/components/AlgorithmCard.vue'
import BoardEmpty from '@/features/coordinator-schedule/ui/components/BoardEmpty.vue'
import HealthRing from '@/features/coordinator-schedule/ui/components/HealthRing.vue'
import PublishDialog from '@/features/coordinator-schedule/ui/components/PublishDialog.vue'
import ReviewBanner from '@/features/coordinator-schedule/ui/components/ReviewBanner.vue'
import ScheduleTable from '@/features/coordinator-schedule/ui/components/ScheduleTable.vue'
import SessionInspector from '@/features/coordinator-schedule/ui/components/SessionInspector.vue'
import SolverOverlay from '@/features/coordinator-schedule/ui/components/SolverOverlay.vue'
import { useUiStore } from '@/store/ui.store'

const { t, te, locale } = useI18n()
const toast = useToast()
const uiStore = useUiStore()

const {
  saving,
  publishing,
  generating,
  initialized,
  selectedAlgorithm,
  faculties,
  canScopeByFaculty,
  canScopeByDepartment,
  departments,
  allDepartments,
  scopeDepartmentId,
  inScope,
  referenceGaps,
  strandedSessions,
  scopeFacultyId,
  previewOpen,
  editableDraft,
  generatedDraft,
  activeSemester,
  enabledStudyDayValues,
  timeSlots,
  stepMinutes,
  defaultMeetingMinutes,
  dayWindows,
  planStatus,
  hasUnsavedChanges,
  lastGenerationStats,
  lastGenerationFailure,
  activeJob,
  generation,
  canUpdate,
  canSeeCourses,
  canGenerate,
  canPublish,
  seatShortfalls,
  offeredCourses,
  allRooms,
  allInstructors,
  addSession,
  removeSession,
  clearSessions,
  sectionOf,
  roomOf,
  analyzeDraft,
  moveSession,
  moveGeneratedSession,
  lastPublishProblem,
  planDraftRepair,
  saveChanges,
  publishDraft,
  getLectureStudents,
  generate,
  confirmGenerated,
  cancelPreview,
} = useCoordinatorWeeklySchedulePage()

const boardEl = ref(null)
const studioEl = ref(null)
const tableRef = ref(null)
const searchEl = ref(null)

function formatNumber(value, digits = 0) {
  return new Intl.NumberFormat(locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-US', {
    maximumFractionDigits: digits,
  }).format(value)
}

/** A college's name in the reader's language, Arabic first. */
function facultyName(faculty) {
  const ar = `${faculty?.name_ar || ''}`.trim()
  const en = `${faculty?.name_en || ''}`.trim()
  return locale.value === 'ar' ? ar || en : en || ar
}

/** What the chosen scope means, said in the words of the thing chosen. */
const scopeHint = computed(() => {
  const base = 'pages.coordinatorWeeklySchedule.scope'
  if (scopeDepartmentId.value) {
    const department = departments.value.find((item) => item.id === scopeDepartmentId.value)
    return t(`${base}.hintDepartment`, { name: facultyName(department) })
  }
  if (scopeFacultyId.value) return t(`${base}.hintOne`)
  return t(`${base}.hintAll`)
})

/* ---- What the board shows ------------------------------------------------------ */

const days = computed(() =>
  enabledStudyDayValues.value.map((value) => ({ value, label: dayName(value, locale.value) })),
)

const reviewing = computed(() => previewOpen.value && Boolean(generatedDraft.value))
const showing = ref('generated')

/** Every lecture of the week on screen, whatever the scope. */
const allSessions = computed(() => {
  const source =
    reviewing.value && showing.value === 'generated' ? generatedDraft.value : editableDraft.value
  return source?.sessions ?? []
})

// Only the week that was asked for: a schedule built for Informatics has no
// business still being on screen once Business Administration is chosen.
const shownSessions = computed(() => allSessions.value.filter((session) => inScope(session)))

/* ---- Building the week by hand ------------------------------------------------ */

/**
 * A coordinator who knows their institution often wants to lay the week out
 * themselves rather than correct a generated one. While this is on, an empty
 * cell offers to take a lecture and a placed one offers to give it back; every
 * check the board already runs applies exactly as it does to a generated week.
 */
const buildingByHand = ref(false)
const addOpen = ref(false)
const addSlot = ref({ day: '', start: '', end: '' })

function openAddLecture(slot) {
  if (!canUpdate.value || planStatus.value === 'published') return
  addSlot.value = { day: slot?.day || '', start: slot?.start || '', end: '' }
  addOpen.value = true
}

function placeLecture(payload) {
  const id = addSession(payload)
  addOpen.value = false
  if (!id) {
    toast.error(t('pages.coordinatorWeeklySchedule.addLecture.failed'))
    return
  }
  selectedId.value = id
  toast.success(t('pages.coordinatorWeeklySchedule.addLecture.placed'))
  nextTick(() => tableRef.value?.reveal(id))
}

function dropLecture(session) {
  if (!session?.id) return
  if (removeSession(session.id)) {
    if (selectedId.value === session.id) selectedId.value = ''
    toast.success(t('pages.coordinatorWeeklySchedule.addLecture.removed'))
  }
}

function clearBoard() {
  if (clearSessions()) toast.success(t('pages.coordinatorWeeklySchedule.addLecture.cleared'))
}

const editableAnalysis = computed(() => analyzeDraft(editableDraft.value))
const generatedAnalysis = computed(() =>
  generatedDraft.value ? analyzeDraft(generatedDraft.value) : null,
)
const analysis = computed(() =>
  reviewing.value && showing.value === 'generated' && generatedAnalysis.value
    ? generatedAnalysis.value
    : editableAnalysis.value,
)

/**
 * The generation studio is open while there is no week to look at, and folded
 * away once there is: the board is what this page is for, and it used to sit
 * below a screenful of controls that had already done their job.
 */
const studioOpen = ref(true)

watch(
  () => shownSessions.value.length > 0,
  (hasWeek) => {
    studioOpen.value = !hasWeek
  },
  { immediate: true },
)

const conflictSet = computed(() => new Set(analysis.value.conflictIds))
const issues = computed(() => summarizeIssues(analysis.value.errors))

const editable = computed(
  () =>
    canUpdate.value && !reviewing.value && !generating.value && planStatus.value !== 'published',
)

/**
 * Whether lectures can be dragged. A generated week is a proposal and can be
 * adjusted before it is accepted, not only after: moving a lecture there moves
 * it in the proposal.
 */
const movable = computed(() => {
  if (!canUpdate.value || generating.value) return false
  if (reviewing.value) return showing.value === 'generated'
  return planStatus.value !== 'published'
})

const labIds = computed(
  () =>
    new Set(
      shownSessions.value
        .filter((session) => sectionOf(session)?.section_type === 'lab')
        .map((s) => s.id),
    ),
)

// While reviewing, sessions placed differently from the current draft wear a "New" badge.
const freshIds = computed(() =>
  reviewing.value && showing.value === 'generated'
    ? changedPlacements(generatedDraft.value.sessions, editableDraft.value.sessions)
    : new Set(),
)

/* ---- Numbers ------------------------------------------------------------------------ */

function instructorBalance(sessions) {
  const loads = new Map()
  for (const session of sessions)
    loads.set(session.instructor_id, (loads.get(session.instructor_id) ?? 0) + 1)
  const values = [...loads.values()]
  if (!values.length) return 100
  return Math.max(0, 100 - (Math.max(...values) - Math.min(...values)) * 10)
}

const stats = computed(() => {
  const sessions = shownSessions.value
  const conflicted = sessions.filter((session) => conflictSet.value.has(session.id)).length
  return {
    sessions: sessions.length,
    rooms: new Set(sessions.map((session) => session.room_id).filter(Boolean)).size,
    instructors: new Set(sessions.map((session) => session.instructor_id).filter(Boolean)).size,
    conflicted,
    conflictFree: sessions.length
      ? Math.round(((sessions.length - conflicted) / sessions.length) * 100)
      : 100,
    balance: instructorBalance(sessions),
  }
})

const heroStats = computed(() => [
  {
    key: 'sessions',
    icon: 'bi bi-grid-3x3-gap',
    label: t('pages.coordinatorWeeklySchedule.kpis.totalSessions'),
    value: stats.value.sessions,
  },
  {
    key: 'rooms',
    icon: 'bi bi-door-open',
    label: t('pages.coordinatorWeeklySchedule.kpis.rooms'),
    value: stats.value.rooms,
  },
  {
    key: 'instructors',
    icon: 'bi bi-person-video3',
    label: t('pages.coordinatorWeeklySchedule.kpis.instructors'),
    value: stats.value.instructors,
  },
  {
    key: 'balance',
    icon: 'bi bi-speedometer2',
    label: t('pages.coordinatorWeeklySchedule.kpis.instructorBalance'),
    value: stats.value.balance,
    suffix: '%',
  },
  {
    key: 'conflicts',
    icon: 'bi bi-exclamation-triangle',
    label: t('pages.coordinatorWeeklySchedule.kpis.conflicts'),
    value: stats.value.conflicted,
    tone: stats.value.conflicted ? 'bad' : 'good',
  },
])

const statusKey = computed(() => {
  if (reviewing.value) return 'reviewing'
  return planStatus.value === 'published' ? 'published' : 'draft'
})

/* ---- Filters and focus ---------------------------------------------------------------- */

const query = ref('')
const instructorFilter = ref('')
const roomFilter = ref('')
const conflictsOnly = ref(false)
const heatmap = ref(false)
const compact = ref(false)

function uniqueOptions(idKey, nameKey) {
  const all = [...(editableDraft.value?.sessions ?? []), ...(generatedDraft.value?.sessions ?? [])]
  const byId = new Map()
  for (const session of all) {
    if (session[idKey] && !byId.has(session[idKey]))
      byId.set(session[idKey], session[nameKey] || session[idKey])
  }
  return [...byId.entries()]
    .map(([id, name]) => ({ id, name }))
    .sort((a, b) => `${a.name}`.localeCompare(`${b.name}`, locale.value))
}

const instructorOptions = computed(() => uniqueOptions('instructor_id', 'instructor_name'))
const roomOptions = computed(() => uniqueOptions('room_id', 'room_name'))

/** Sessions that match every active filter; null means "no filter, show all". */
const highlightIds = computed(() => {
  const needle = query.value.trim().toLowerCase()
  if (!needle && !instructorFilter.value && !roomFilter.value && !conflictsOnly.value) return null
  const ids = new Set()
  for (const session of shownSessions.value) {
    if (instructorFilter.value && session.instructor_id !== instructorFilter.value) continue
    if (roomFilter.value && session.room_id !== roomFilter.value) continue
    if (conflictsOnly.value && !conflictSet.value.has(session.id)) continue
    if (
      needle &&
      ![session.course_code, session.course_name, session.instructor_name, session.room_name].some(
        (value) => `${value || ''}`.toLowerCase().includes(needle),
      )
    ) {
      continue
    }
    ids.add(session.id)
  }
  return ids
})

function clearLens() {
  query.value = ''
  instructorFilter.value = ''
  roomFilter.value = ''
  conflictsOnly.value = false
}

/* ---- Selection and inspector ------------------------------------------------------------ */

const selectedId = ref('')
const selectedSession = computed(
  () => shownSessions.value.find((session) => session.id === selectedId.value) ?? null,
)

function selectSession(session) {
  selectedId.value = selectedId.value === session.id ? '' : session.id
}

const inspectorDetails = computed(() => {
  const session = selectedSession.value
  if (!session) return {}
  const section = sectionOf(session)
  const room = roomOf(session)
  return {
    hue: courseHue(session.course_code || session.course_id),
    dayLabel: dayName(session.day, locale.value),
    sectionName: section?.section_name ?? '',
    sectionType: section?.section_type ?? '',
    sectionCapacity: Number(section?.capacity) || 0,
    roomCapacity: Number(room?.capacity) || 0,
  }
})

// A room or a teacher can be double-booked by a lecture of another department,
// so clashes are looked for across the whole week, not only the part on screen.
const inspectorClashes = computed(() => clashesFor(selectedSession.value, allSessions.value))

/**
 * Where one lecture could go, worked out once per lecture and week rather than
 * on every movement of the mouse while it is being dragged.
 */
let dropCache = { id: '', week: null, map: null }

function dropsFor(session) {
  if (dropCache.id === session.id && dropCache.week === allSessions.value && dropCache.map) {
    return dropCache.map
  }
  const map = predictDrops(
    session,
    allSessions.value,
    days.value,
    timeSlots.value,
    dayWindows.value,
  )
  dropCache = { id: session.id, week: allSessions.value, map }
  return map
}

function predictFor(id, day, start) {
  const session = allSessions.value.find((item) => item.id === id)
  if (!session) return 'blocked'
  return dropsFor(session).get(cellKey(day, start)) ?? 'blocked'
}

function predictMove(day, start) {
  const session = selectedSession.value
  if (!session) return 'self'
  return predictFor(session.id, day, start)
}

function focusOn(kind) {
  const session = selectedSession.value
  if (!session) return
  clearLens()
  if (kind === 'instructor') instructorFilter.value = session.instructor_id
  else if (kind === 'room') roomFilter.value = session.room_id
  else query.value = session.course_code || session.course_name
  selectedId.value = ''
}

/* ---- Editing with undo / redo -------------------------------------------------------------- */

const history = useScheduleHistory((id, placement) =>
  moveSession(id, placement.day, placement.start, placement.room_id ?? null),
)

/** Moves a lecture of the working week and remembers it, so Ctrl+Z can undo it. */
function moveAndRecord(id, day, start) {
  const session = editableDraft.value.sessions.find((item) => item.id === id)
  if (!session) return false
  const from = { day: session.day, start: session.start, room_id: session.room_id }
  if (!moveSession(id, day, start)) return false
  history.record({ id, from, to: { day, start, room_id: session.room_id } })
  return true
}

function applyMove({ id, day, start }) {
  if (!movable.value) return
  const verdict = predictFor(id, day, start)

  // Adjusting a proposal moves it in the proposal: nothing is saved until the
  // week is accepted, and there is no history to undo there.
  const moved = reviewing.value
    ? moveGeneratedSession(id, day, start)
    : moveAndRecord(id, day, start)

  if (!moved) {
    // It would have run past the end of the day or into a break at its own length.
    toast.warning(t('pages.coordinatorWeeklySchedule.toasts.moveNoRoom'))
    return
  }
  // Allowed, and marked in red on the table, but said out loud as well.
  if (verdict === 'clash')
    toast.warning(t('pages.coordinatorWeeklySchedule.board.table.movedIntoClash'))
  nextTick(() => tableRef.value?.reveal(id))
}

/* ---- Clearing the clashes the board can clear ------------------------------------------ */

const repairing = ref(false)

/**
 * Moves lectures out of every clash that moving can settle: a double-booked
 * room or teacher, a lecture on a blocked slot, a lab outside a lab. Nothing is
 * deleted, and each move is recorded, so Ctrl+Z still walks it back. Lectures
 * whose course, section or teacher no longer holds cannot be repaired here and
 * are reported instead.
 */
function fixIssues() {
  if (!editable.value || repairing.value) return
  repairing.value = true
  try {
    const { moves, unresolved } = planDraftRepair()
    let applied = 0
    for (const move of moves) {
      const session = editableDraft.value.sessions.find((item) => item.id === move.id)
      if (!session) continue
      const from = { day: session.day, start: session.start, room_id: session.room_id }
      if (!moveSession(move.id, move.to.day, move.to.start, move.to.room_id)) continue
      history.record({ id: move.id, from, to: { ...move.to } })
      applied += 1
    }

    const base = 'pages.coordinatorWeeklySchedule.toasts'
    const left = unresolved.length
    if (applied && left) toast.info(t(`${base}.repairPartial`, { count: applied, left }))
    else if (applied) toast.success(t(`${base}.repairDone`, { count: applied }))
    else if (left) toast.warning(t(`${base}.repairStuck`, { count: left }))
    else toast.info(t(`${base}.repairNothing`))
  } finally {
    repairing.value = false
  }
}

/* ---- Seats: courses with more students than places ------------------------------------- */

const seatsDismissed = ref(false)

/** Named courses first, so the note says which ones rather than only how many. */
const seatNote = computed(() => {
  const rows = seatShortfalls.value
  if (seatsDismissed.value || !rows.length) return null
  return {
    courses: rows.length,
    students: rows.reduce((sum, row) => sum + row.shortfall, 0),
    openYears: rows.filter((row) => row.openToEveryYear).length,
    examples: rows
      .slice(0, 3)
      .map((row) => `${row.code} ${row.seats}/${row.eligible}`)
      .join(' · '),
  }
})

function moveSelected({ day, start }) {
  if (!selectedSession.value) return
  applyMove({ id: selectedSession.value.id, day, start })
}

function undo() {
  if (!editable.value) return
  const entry = history.undo()
  if (entry) nextTick(() => tableRef.value?.reveal(entry.id))
}

function redo() {
  if (!editable.value) return
  const entry = history.redo()
  if (entry) nextTick(() => tableRef.value?.reveal(entry.id))
}

async function save() {
  if (!editable.value || saving.value || !hasUnsavedChanges.value) return
  const saved = await saveChanges()
  if (saved) {
    // The server re-issues session ids on save, so older history no longer applies.
    history.clear()
    toast.success(t('pages.coordinatorWeeklySchedule.toasts.saved'))
    return
  }
  toast.error(
    t(
      editableAnalysis.value.errors.length
        ? 'pages.coordinatorWeeklySchedule.errors.invalidSchedule'
        : 'pages.coordinatorWeeklySchedule.errors.saveFailed',
    ),
  )
}

/* ---- Generation ------------------------------------------------------------------------------ */

const generationStartedAt = ref(Date.now())

const canRunGeneration = computed(
  () =>
    canGenerate.value && initialized.value && Boolean(activeSemester.value) && !generating.value,
)

const failureMessage = computed(() => {
  const failure = lastGenerationFailure.value
  if (!failure) return ''
  const base = 'pages.coordinatorWeeklySchedule.generation.failed'
  if (failure.code === 'infeasible') {
    return failure.hardViolations
      ? t(`${base}.infeasible`, { count: failure.hardViolations })
      : t(`${base}.infeasibleGeneric`)
  }
  return t(`${base}.${['request', 'job', 'timeout'].includes(failure.code) ? failure.code : 'job'}`)
})

async function runGenerate() {
  if (!canRunGeneration.value) return
  selectedId.value = ''
  generationStartedAt.value = Date.now()
  boardEl.value?.scrollIntoView({
    block: 'start',
    behavior: uiStore.isMotionReduced ? 'auto' : 'smooth',
  })

  const { produced } = await generate()
  if (!produced) {
    // The reason is shown once, next to the Generate button; bring it into view.
    studioEl.value?.scrollIntoView({
      block: 'center',
      behavior: uiStore.isMotionReduced ? 'auto' : 'smooth',
    })
    return
  }
  // The review banner (and its issues strip) is the feedback; no extra toast.
  showing.value = 'generated'
}

function discardGenerated() {
  cancelPreview()
  showing.value = 'generated'
}

// Intl unit formatting gives "4.2 sec" / "4.2 ث" rather than a hard-coded suffix.
function formatDuration(ms) {
  const tag = locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-US'
  const unit = (value, name, digits = 0) =>
    new Intl.NumberFormat(tag, {
      style: 'unit',
      unit: name,
      unitDisplay: 'short',
      maximumFractionDigits: digits,
    }).format(value)
  const seconds = Math.max(0, ms) / 1000
  if (seconds < 60) return unit(seconds, 'second', 1)
  return `${unit(Math.floor(seconds / 60), 'minute')} ${unit(Math.round(seconds % 60), 'second')}`
}

const reviewMetrics = computed(() => {
  const meta = generatedDraft.value?.meta ?? {}
  const label = (key) => t(`pages.coordinatorWeeklySchedule.review.metrics.${key}`)
  const rows = [
    {
      key: 'algorithm',
      label: label('algorithm'),
      value: t(
        (lastGenerationStats.value?.algorithm || selectedAlgorithm.value) === 'backtracking'
          ? 'pages.coordinatorWeeklySchedule.algorithms.backtracking'
          : 'pages.coordinatorWeeklySchedule.algorithms.genetic',
      ),
    },
    lastGenerationStats.value && {
      key: 'duration',
      label: label('duration'),
      value: formatDuration(lastGenerationStats.value.durationMs),
      icon: 'bi bi-stopwatch',
    },
    {
      key: 'sessions',
      label: label('sessions'),
      value: formatNumber(generatedDraft.value?.sessions?.length ?? 0),
    },
    {
      key: 'changes',
      label: label('changes'),
      value: formatNumber(
        changedPlacements(generatedDraft.value?.sessions, editableDraft.value?.sessions).size,
      ),
    },
    meta.hard_violations !== undefined && {
      key: 'hardViolations',
      label: label('hardViolations'),
      value: formatNumber(Number(meta.hard_violations) || 0),
      tone: Number(meta.hard_violations) ? 'bad' : 'good',
      icon: Number(meta.hard_violations) ? 'bi bi-x-octagon-fill' : 'bi bi-check-circle-fill',
    },
    meta.soft_penalty !== undefined && {
      key: 'softPenalty',
      label: label('softPenalty'),
      value: formatNumber(Number(meta.soft_penalty) || 0, 2),
    },
    meta.fitness !== undefined && {
      key: 'fitness',
      label: label('fitness'),
      value: formatNumber(Number(meta.fitness) || 0, 3),
    },
    meta.generations !== undefined && {
      key: 'generations',
      label: label('generations'),
      value: formatNumber(Number(meta.generations) || 0),
    },
    meta.backtracks !== undefined && {
      key: 'backtracks',
      label: label('backtracks'),
      value: formatNumber(Number(meta.backtracks) || 0),
    },
    meta.recursive_steps !== undefined && {
      key: 'recursiveSteps',
      label: label('recursiveSteps'),
      value: formatNumber(Number(meta.recursive_steps) || 0),
    },
  ]
  return rows.filter(Boolean)
})

/* ---- Publishing ------------------------------------------------------------------------------------ */

const publishOpen = ref(false)
const publishTarget = ref('draft')

function openPublish(target) {
  publishTarget.value = target
  publishOpen.value = true
}

const publishStats = computed(() => {
  const sessions =
    (publishTarget.value === 'generated' ? generatedDraft.value : editableDraft.value)?.sessions ??
    []
  return [
    {
      key: 'sessions',
      label: t('pages.coordinatorWeeklySchedule.review.metrics.sessions'),
      value: sessions.length,
    },
    {
      key: 'instructors',
      label: t('pages.coordinatorWeeklySchedule.kpis.instructors'),
      value: new Set(sessions.map((session) => session.instructor_id).filter(Boolean)).size,
    },
    {
      key: 'rooms',
      label: t('pages.coordinatorWeeklySchedule.kpis.rooms'),
      value: new Set(sessions.map((session) => session.room_id).filter(Boolean)).size,
    },
  ]
})

/**
 * Which departments the week being published covers, and which have no
 * lectures in it yet. A week is published department by department, so the
 * ones still missing are named rather than silently left out.
 */
const publishNotes = computed(() => {
  const sessions =
    (publishTarget.value === 'generated' ? generatedDraft.value : editableDraft.value)?.sessions ??
    []
  const courseDepartment = new Map(
    offeredCourses.value.map((course) => [course.id, course.department_id]),
  )
  const present = new Set(
    sessions.map((session) => courseDepartment.get(session.course_id)).filter(Boolean),
  )
  const offering = new Set([...courseDepartment.values()].filter(Boolean))
  const byId = new Map(allDepartments.value.map((item) => [item.id, item]))

  const names = (ids) =>
    ids
      .map((id) => facultyName(byId.get(id)))
      .filter(Boolean)
      .sort((a, b) => a.localeCompare(b, locale.value))
  const covered = names([...present])
  const missing = names([...offering].filter((id) => !present.has(id)))

  const base = 'pages.coordinatorWeeklySchedule.publishDialog'
  const joiner = locale.value === 'ar' ? '، ' : ', '
  const out = []
  if (covered.length) {
    out.push({ tone: 'ok', text: t(`${base}.covers`, { names: covered.join(joiner) }) })
  }
  if (missing.length) {
    out.push({ tone: 'warn', text: t(`${base}.notYet`, { names: missing.join(joiner) }) })
  }

  // Contracts: over the maximum stops the week, under the minimum does not —
  // the hours come from the sections a teacher is given, not from the table.
  const { over, under } = teacherLoads(sessions)
  const list = (rows, limitKey) => {
    const shown = rows
      .slice(0, 6)
      .map((row) =>
        t(`${base}.teacherHours`, { name: row.name, hours: row.hours, limit: row[limitKey] }),
      )
    if (rows.length > 6) shown.push(t(`${base}.andMore`, { count: rows.length - 6 }))
    return shown.join(joiner)
  }
  if (over.length) {
    out.push({
      tone: 'bad',
      text: t(`${base}.overMax`, { count: over.length, names: list(over, 'max') }),
    })
  }
  if (under.length) {
    out.push({
      tone: 'warn',
      text: t(`${base}.underMin`, { count: under.length, names: list(under, 'min') }),
    })
  }
  return out
})

/** Each teacher's hours in a week, against their contract. */
function teacherLoads(sessions) {
  const minutes = new Map()
  for (const session of sessions) {
    if (!session.instructor_id) continue
    const [sh, sm] = `${session.start}`.split(':').map(Number)
    const [eh, em] = `${session.end}`.split(':').map(Number)
    const length = eh * 60 + em - (sh * 60 + sm)
    if (Number.isFinite(length) && length > 0) {
      minutes.set(session.instructor_id, (minutes.get(session.instructor_id) ?? 0) + length)
    }
  }
  const over = []
  const under = []
  for (const teacher of allInstructors.value) {
    const taught = minutes.get(teacher.id)
    if (!taught) continue
    const hours = Math.round((taught / 60) * 10) / 10
    const min = Number(teacher.min_work_hours_per_week) || 0
    const max = Number(teacher.max_work_hours_per_week) || 0
    const row = { name: teacher.name || teacher.id, hours, min, max }
    if (max > 0 && hours > max) over.push(row)
    else if (min > 0 && hours < min) under.push(row)
  }
  const byName = (a, b) => `${a.name}`.localeCompare(`${b.name}`, locale.value)
  return { over: over.sort(byName), under: under.sort(byName) }
}

/** Every reason the last publish was refused for, in words — never the server's own. */
const publishProblem = computed(() => {
  const problem = lastPublishProblem.value
  if (!problem) return null
  const base = 'pages.coordinatorWeeklySchedule.publishDialog.problems'
  if (problem.kind !== 'reasons') {
    const kind = ['network', 'board'].includes(problem.kind) ? problem.kind : 'server'
    return { title: t(`${base}.${kind}`), reasons: [] }
  }
  return {
    title: t(`${base}.refused`),
    reasons: problem.reasons.map(({ key, count }) =>
      te(`${base}.reasons.${key}`)
        ? t(`${base}.reasons.${key}`, { count })
        : t(`${base}.reasons.other`, { count }),
    ),
  }
})

// A new attempt starts without the last one's reason.
watch(publishOpen, (open) => {
  if (open) lastPublishProblem.value = null
})

/** The board itself still shows clashes or broken rules. */
const publishHasConflicts = computed(() => {
  const target =
    publishTarget.value === 'generated' ? generatedAnalysis.value : editableAnalysis.value
  return Boolean(target?.errors.length)
})

const publishBlocked = computed(() => {
  if (publishHasConflicts.value) return true
  // Somebody over their contracted maximum is refused by the server anyway;
  // the dialog already says who, so the button does not pretend otherwise.
  const sessions =
    (publishTarget.value === 'generated' ? generatedDraft.value : editableDraft.value)?.sessions ??
    []
  return teacherLoads(sessions).over.length > 0
})

const publishBusy = computed(
  () => publishing.value || saving.value || (generating.value && !generation.value.active),
)

async function confirmPublish() {
  if (publishBlocked.value || publishBusy.value) return
  const ok = publishTarget.value === 'generated' ? await confirmGenerated() : await publishDraft()
  if (!ok) {
    // The dialog stays open with the reason in it; the toast only points there.
    toast.error(
      publishProblem.value?.title || t('pages.coordinatorWeeklySchedule.errors.publishFailed'),
    )
    return
  }
  publishOpen.value = false
  history.clear()
  showing.value = 'generated'
  toast.success(
    t(
      publishTarget.value === 'generated'
        ? 'pages.coordinatorWeeklySchedule.toasts.generatedSaved'
        : 'pages.coordinatorWeeklySchedule.toasts.published',
    ),
  )
}

/* ---- Keyboard ------------------------------------------------------------------------------------------ */

function onKeydown(event) {
  const tag = `${event.target?.tagName || ''}`.toLowerCase()
  const typing = ['input', 'select', 'textarea'].includes(tag) || event.target?.isContentEditable
  const mod = event.ctrlKey || event.metaKey
  const key = `${event.key || ''}`.toLowerCase()

  if (mod && key === 's') {
    event.preventDefault()
    save()
  } else if (mod && key === 'z' && !typing) {
    event.preventDefault()
    if (event.shiftKey) redo()
    else undo()
  } else if (mod && key === 'y' && !typing) {
    event.preventDefault()
    redo()
  } else if (key === 'escape' && !publishOpen.value) {
    if (selectedId.value) selectedId.value = ''
    else clearLens()
  } else if (key === '/' && !typing) {
    event.preventDefault()
    searchEl.value?.focus()
  }
}

/* ---- Leaving with unsaved changes ------------------------------------------------------------------------ */

function onBeforeUnload(event) {
  if (!hasUnsavedChanges.value) return
  event.preventDefault()
  event.returnValue = ''
}

onBeforeRouteLeave(() => {
  if (hasUnsavedChanges.value && !window.confirm(t('pages.coordinatorWeeklySchedule.unsavedLeave')))
    return false
  return true
})

// A lecture that disappears (for example when switching versions) closes the inspector.
watch(selectedSession, (session) => {
  if (!session) selectedId.value = ''
})

onMounted(() => {
  window.addEventListener('keydown', onKeydown)
  window.addEventListener('beforeunload', onBeforeUnload)
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKeydown)
  window.removeEventListener('beforeunload', onBeforeUnload)
})
</script>

<style scoped>
/* A timetable that is still there but cannot be drawn on the current grid. */
.stranded {
  display: flex;
  align-items: flex-start;
  gap: 0.6rem;
  padding: 0.85rem 1rem;
  border: 1px solid color-mix(in srgb, #d97706 34%, transparent);
  border-radius: var(--ot-r-md, 16px);
  background: color-mix(in srgb, #d97706 8%, var(--ot-surface, #fff));
  color: #92400e;
  font-size: 0.82rem;
}

.stranded__text {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0.15rem;
  min-width: 0;
}

.stranded__text span {
  color: var(--ot-text-muted, #5b6081);
  line-height: 1.6;
  overflow-wrap: anywhere;
}

/* While the week is being laid out by hand, the footer says so rather than
   giving the usual drag-and-drop hint. */
.board__foot.is-building {
  color: var(--ot-brand-700, #4a32cf);
  font-weight: 700;
}

.ws {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(14px, 1.6vw, 20px);
  max-width: 1640px;
  margin-inline: auto;
  padding-bottom: 40px;
}

/* ====================== Hero ====================== */

.hero {
  position: relative;
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
  animation: rise 760ms var(--ot-ease-out) both;
}

@keyframes rise {
  0% {
    opacity: 0;
    transform: translateY(-14px);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

.hero__cover {
  position: relative;
  height: 108px;
  overflow: hidden;
  background: linear-gradient(
    115deg,
    #1e1b8f 0%,
    #3b2fd9 26%,
    var(--ot-brand-500) 50%,
    #0ea5e9 78%,
    #22d3ee 100%
  );
}

.hero__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(40px);
  mix-blend-mode: screen;
  opacity: 0.8;
}

.hero__orb--a {
  width: 300px;
  height: 300px;
  top: -160px;
  inset-inline-start: 6%;
  background: radial-gradient(circle, #f0abfc 0%, transparent 66%);
  animation: orb-a 15s var(--ot-ease) infinite alternate;
}

.hero__orb--b {
  width: 340px;
  height: 340px;
  top: -180px;
  inset-inline-end: 12%;
  background: radial-gradient(circle, #a5f3fc 0%, transparent 66%);
  animation: orb-b 18s var(--ot-ease) infinite alternate;
}

.hero__orb--c {
  width: 240px;
  height: 240px;
  bottom: -170px;
  inset-inline-start: 46%;
  background: radial-gradient(circle, #fde68a 0%, transparent 66%);
  animation: orb-c 12s var(--ot-ease) infinite alternate;
}

@keyframes orb-a {
  100% {
    transform: translate3d(140px, 40px, 0) scale(1.2);
  }
}

@keyframes orb-b {
  100% {
    transform: translate3d(-160px, 60px, 0) scale(0.85);
  }
}

@keyframes orb-c {
  100% {
    transform: translate3d(-90px, -50px, 0) scale(1.3);
  }
}

/* A faint timetable grid drifts across the cover. */
.hero__grid {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgba(255, 255, 255, 0.14) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255, 255, 255, 0.14) 1px, transparent 1px);
  background-size: 44px 26px;
  -webkit-mask-image: linear-gradient(to bottom, rgba(0, 0, 0, 0.9), transparent 95%);
  mask-image: linear-gradient(to bottom, rgba(0, 0, 0, 0.9), transparent 95%);
  animation: grid-drift 30s linear infinite;
}

@keyframes grid-drift {
  to {
    background-position: 440px 0;
  }
}

.hero__body {
  position: relative;
  display: flex;
  align-items: flex-end;
  gap: 20px;
  padding: 0 26px 18px;
}

.hero__ring {
  width: 112px;
  height: 112px;
  flex-shrink: 0;
  margin-top: -56px;
  padding: 7px;
  border-radius: 50%;
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-lg);
  animation: pop 900ms var(--ot-ease-spring) 200ms both;
}

@keyframes pop {
  0% {
    opacity: 0;
    transform: translateY(18px) scale(0.6);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

.hero__text {
  flex: 1;
  min-width: 0;
  padding-top: 12px;
  animation: text-in 700ms var(--ot-ease-out) 320ms both;
}

@keyframes text-in {
  0% {
    opacity: 0;
    transform: translateY(10px);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

.hero__eyebrow {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 0.7rem;
  font-weight: 800;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  color: var(--ot-brand-600);
}

.hero__title {
  margin: 3px 0 0;
  font-size: clamp(1.25rem, 2vw, 1.6rem);
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--ot-text);
}

.hero__chips {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin-top: 9px;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 26px;
  padding: 0 11px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 800;
}

.chip__dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: currentColor;
}

.chip--draft {
  background: color-mix(in srgb, var(--ot-amber) 16%, transparent);
  color: #b45309;
}

.chip--published {
  background: color-mix(in srgb, var(--ot-emerald) 16%, transparent);
  color: #047857;
}

.chip--reviewing {
  background: color-mix(in srgb, var(--ot-violet) 14%, transparent);
  color: #7e22ce;
}

.chip--reviewing .chip__dot {
  animation: blink 1.2s var(--ot-ease) infinite;
}

.chip--unsaved {
  background: color-mix(in srgb, var(--ot-brand-500) 12%, transparent);
  color: var(--ot-brand-700);
}

.chip--saved {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

@keyframes blink {
  50% {
    opacity: 0.3;
  }
}

.hero__hint {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.hero__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  flex-shrink: 0;
  animation: text-in 700ms var(--ot-ease-out) 420ms both;
}

.hist {
  display: inline-flex;
  padding: 3px;
  border-radius: 12px;
  background: var(--ot-surface-3);
  border: 1px solid var(--ot-border);
}

.hist__btn {
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border: none;
  border-radius: 9px;
  background: transparent;
  color: var(--ot-text);
  font-size: 16px;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.hist__btn:hover:not(:disabled) {
  background: var(--ot-surface);
  transform: rotate(-12deg);
}

.hist__btn:last-child:hover:not(:disabled) {
  transform: rotate(12deg);
}

.hist__btn:disabled {
  color: var(--ot-text-faint);
  cursor: not-allowed;
}

.hist__btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* KPI strip: equal cells divided by hairlines */
.hero__stats {
  display: grid;
  grid-template-columns: repeat(5, minmax(0, 1fr));
  margin: 0;
  border-top: 1px solid var(--ot-border-soft);
}

.stat {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
  padding: 14px 24px;
  border-inline-start: 1px solid var(--ot-border-soft);
  animation: text-in 640ms var(--ot-ease-out) backwards;
  animation-delay: calc(480ms + var(--s) * 70ms);
}

.stat:first-child {
  border-inline-start: none;
}

.stat__label {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  font-size: 0.64rem;
  font-weight: 800;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.stat__value {
  margin: 0;
  font-size: 1.45rem;
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.stat__value small {
  font-size: 0.85rem;
}

.stat__value.is-bad {
  color: #e11d48;
}

.stat__value.is-good {
  color: #059669;
}

/* ====================== Studio ====================== */

.studio {
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  animation: text-in 700ms var(--ot-ease-out) 200ms both;
}

.studio__chev {
  margin-inline-start: auto;
  color: var(--ot-text-faint);
  font-size: 0.9rem;
}

.studio.is-shut {
  padding-bottom: 0;
}

.studio__head {
  display: flex;
  align-items: flex-start;
  gap: 14px;
  padding: 20px 22px 0;
  inline-size: 100%;
  border: none;
  background: none;
  font: inherit;
  text-align: start;
  cursor: pointer;
}

.studio__icon {
  display: grid;
  place-items: center;
  width: 40px;
  height: 40px;
  flex-shrink: 0;
  border-radius: 12px;
  background: linear-gradient(140deg, var(--ot-brand-500), var(--ot-cyan));
  color: #fff;
  font-size: 18px;
  box-shadow: var(--ot-shadow-glow-soft);
}

.studio.is-busy .studio__icon {
  animation: think 1.4s var(--ot-ease) infinite;
}

@keyframes think {
  50% {
    transform: scale(1.1) rotate(8deg);
  }
}

.studio__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
}

.studio__subtitle {
  margin: 3px 0 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.studio__grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr) minmax(0, 1fr) minmax(220px, 0.8fr);
  gap: 14px;
  padding: 18px 22px 22px;
}

.studio__algos {
  display: contents;
}

/* ---- Launch button: a glowing, rotating halo around the call to action ---- */

.gaps {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0.4rem;
  padding: 0.85rem 1rem;
  border: 1px solid color-mix(in srgb, #d97706 32%, transparent);
  border-radius: 0.8rem;
  background: color-mix(in srgb, #d97706 7%, var(--ot-surface, #fff));
}

.gaps__title {
  display: flex;
  align-items: center;
  gap: 0.45rem;
  font-size: 0.85rem;
  font-weight: 700;
  color: #92400e;
}

.gaps__body {
  margin: 0;
  font-size: 0.8rem;
  line-height: 1.6;
  color: var(--ot-text-muted, #64748b);
  overflow-wrap: anywhere;
}

.gaps__list {
  margin: 0;
  padding-inline-start: 1.1rem;
  font-size: 0.8rem;
  color: var(--ot-text, #0f172a);
}

/* ---- Which college the week is built for -------------------------------------- */

.scope {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0.4rem;
  align-content: start;
}

.scope__label {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  font-size: 0.78rem;
  font-weight: 600;
  color: var(--ot-text-muted, #64748b);
}

/* College and department side by side where there is room for both, stacked
   where there is not. */
.scope__row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
  gap: 0.5rem;
}

.scope__field {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
}

.scope__select {
  inline-size: 100%;
  appearance: none;
  padding-block: 0.6rem;
  padding-inline: 0.85rem 2.1rem;
  border: 1px solid var(--ot-border, #e2e8f0);
  border-radius: 0.7rem;
  background: var(--ot-surface, #fff);
  color: var(--ot-text, #0f172a);
  font: inherit;
  font-size: 0.86rem;
  cursor: pointer;
  transition:
    border-color 0.18s ease,
    box-shadow 0.18s ease;
}

.scope__select:focus-visible {
  outline: none;
  border-color: var(--ot-primary, #5a43f0);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-primary, #5a43f0) 18%, transparent);
}

.scope__select:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.scope__chev {
  position: absolute;
  inset-inline-end: 0.8rem;
  inset-block-start: 50%;
  transform: translateY(-50%);
  pointer-events: none;
  font-size: 0.75rem;
  color: var(--ot-text-muted, #64748b);
}

.scope__hint {
  margin: 0;
  font-size: 0.74rem;
  line-height: 1.5;
  color: var(--ot-text-muted, #64748b);
  overflow-wrap: anywhere;
}

.launch {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  align-content: center;
  gap: 10px;
}

.launch__btn {
  position: relative;
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  width: 100%;
  min-height: 68px;
  padding: 2px;
  border: none;
  border-radius: 18px;
  background: transparent;
  font: inherit;
  cursor: pointer;
  isolation: isolate;
  overflow: hidden;
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

.launch__halo {
  position: absolute;
  inset: -60%;
  z-index: -1;
  background: conic-gradient(
    from 0deg,
    var(--ot-brand-500),
    var(--ot-cyan),
    var(--ot-violet),
    var(--ot-pink),
    var(--ot-brand-500)
  );
  animation: halo 4s linear infinite;
}

@keyframes halo {
  to {
    transform: rotate(360deg);
  }
}

.launch__face {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 10px;
  border-radius: 16px;
  background: linear-gradient(120deg, var(--ot-brand-600), var(--ot-brand-700));
  color: #fff;
  font-size: var(--ot-t-base, 1rem);
  font-weight: 800;
  letter-spacing: -0.01em;
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.2);
}

.launch__face i {
  font-size: 19px;
}

.launch__btn:hover:not(:disabled) {
  transform: translateY(-2px) scale(1.01);
}

.launch__btn:hover:not(:disabled) .launch__face i {
  animation: wiggle 700ms var(--ot-ease);
}

@keyframes wiggle {
  25% {
    transform: rotate(-16deg) scale(1.15);
  }
  60% {
    transform: rotate(12deg);
  }
}

.launch__btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.launch__btn:disabled {
  cursor: not-allowed;
  opacity: 0.6;
}

.launch__btn:disabled .launch__halo {
  animation-play-state: paused;
  filter: grayscale(0.7);
}

.launch__spin {
  animation: spin 1.6s linear infinite;
}

@keyframes spin {
  to {
    transform: rotate(360deg);
  }
}

.launch__note,
.launch__fail {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
}

.launch__note {
  color: var(--ot-text-muted);
}

.launch__fail {
  padding: 9px 11px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--ot-danger) 9%, var(--ot-surface));
  color: #9f1239;
  font-weight: 700;
}

/* ====================== Board ====================== */

.board {
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
  scroll-margin-top: 12px;
  animation: text-in 700ms var(--ot-ease-out) 300ms both;
}

.tools {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  padding: 12px 14px;
  border-bottom: 1px solid var(--ot-border);
  background: var(--ot-surface-2);
}

.tools__search {
  display: flex;
  align-items: center;
  gap: 8px;
  flex: 1 1 240px;
  max-width: 340px;
  height: 38px;
  padding: 0 10px 0 12px;
  padding-inline: 12px 8px;
  border-radius: 11px;
  border: 1px solid var(--ot-border-strong);
  background: var(--ot-surface);
  color: var(--ot-text-faint);
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.tools__search:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.tools__search input {
  flex: 1;
  min-width: 0;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  outline: none;
}

.tools__search kbd {
  display: grid;
  place-items: center;
  min-width: 22px;
  height: 22px;
  padding: 0 6px;
  border-radius: 6px;
  border: 1px solid var(--ot-border);
  background: var(--ot-surface-2);
  font-family: inherit;
  font-size: 0.7rem;
  font-weight: 800;
  color: var(--ot-text-faint);
}

.tools__select {
  position: relative;
  display: flex;
  align-items: center;
  height: 38px;
  border-radius: 11px;
  border: 1px solid var(--ot-border-strong);
  background: var(--ot-surface);
  color: var(--ot-text-faint);
}

.tools__select i {
  position: absolute;
  inset-inline-start: 11px;
  pointer-events: none;
}

.tools__select select {
  max-width: 190px;
  height: 100%;
  padding: 0 12px 0 32px;
  padding-inline: 32px 12px;
  border: none;
  border-radius: 11px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  cursor: pointer;
}

.tools__select select:focus {
  outline: none;
}

.tools__select:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.toggle {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  height: 38px;
  padding: 0 12px;
  border-radius: 11px;
  border: 1px solid var(--ot-border-strong);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease);
}

.toggle__count {
  display: grid;
  place-items: center;
  min-width: 22px;
  height: 20px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.68rem;
  font-weight: 800;
}

.toggle--danger.is-on {
  border-color: color-mix(in srgb, var(--ot-danger) 60%, transparent);
  background: color-mix(in srgb, var(--ot-danger) 10%, var(--ot-surface));
  color: #be123c;
}

.toggle--danger.is-on .toggle__count {
  background: #e11d48;
  color: #fff;
}

.toggle:focus-visible,
.views__btn:focus-visible,
.tools__clear:focus-visible,
.issues__show:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.tools__spacer {
  flex: 1;
}

.tools__match {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-brand-700);
}

.tools__clear {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 28px;
  padding: 0 10px;
  border: none;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-brand-500) 12%, transparent);
  color: var(--ot-brand-700);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  cursor: pointer;
}

.views {
  display: inline-flex;
  padding: 3px;
  border-radius: 12px;
  background: var(--ot-surface-3);
  border: 1px solid var(--ot-border);
}

.views__btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 32px;
  padding: 0 11px;
  border: none;
  border-radius: 9px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.views__btn.is-on {
  background: var(--ot-surface);
  color: var(--ot-brand-700);
  box-shadow:
    0 1px 2px rgba(20, 22, 46, 0.08),
    0 4px 12px -4px rgba(76, 64, 196, 0.3);
}

/* ---- Issues strip ---- */

.issues {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  padding: 10px 14px;
  border-bottom: 1px solid color-mix(in srgb, var(--ot-danger) 25%, var(--ot-border));
  background: color-mix(in srgb, var(--ot-danger) 5%, var(--ot-surface));
}

.issues__title {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: 0.68rem;
  font-weight: 800;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  color: #be123c;
}

.issue {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 28px;
  padding: 0 10px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  border: 1px solid color-mix(in srgb, var(--ot-danger) 30%, transparent);
  color: #9f1239;
  font-size: var(--ot-t-xs);
  font-weight: 700;
}

.issue b {
  display: grid;
  place-items: center;
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  background: #e11d48;
  color: #fff;
  font-size: 0.64rem;
}

.issues__show {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 28px;
  margin-inline-start: auto;
  padding: 0 12px;
  border: none;
  border-radius: var(--ot-r-pill);
  background: #e11d48;
  color: #fff;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  cursor: pointer;
}

.issues__fix {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 28px;
  padding: 0 12px;
  border: 1px solid color-mix(in srgb, var(--ot-danger) 35%, transparent);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: #9f1239;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
}

.issues__fix:hover:not(:disabled) {
  background: color-mix(in srgb, var(--ot-danger) 8%, var(--ot-surface));
  transform: translateY(-1px);
}

.issues__fix:disabled {
  opacity: 0.6;
  cursor: progress;
}

.issues__fix:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Seats note: worth knowing, never blocking ---------------------------------- */

.seats {
  display: flex;
  align-items: flex-start;
  gap: 12px;
  padding: 12px 16px;
  border: 1px solid color-mix(in srgb, var(--ot-amber) 32%, transparent);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-amber) 8%, var(--ot-surface));
}

.seats__icon {
  flex: none;
  margin-top: 2px;
  font-size: 15px;
  color: #b45309;
}

.seats__text {
  flex: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 2px;
  min-width: 0;
}

.seats__text strong {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: #92400e;
}

.seats__text span {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  line-height: 1.55;
}

.seats__examples {
  font-family: ui-monospace, 'SFMono-Regular', Menlo, monospace;
  font-size: 0.66rem;
  color: var(--ot-text-faint);
}

.seats__link {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 30px;
  padding: 0 12px;
  border: 1px solid color-mix(in srgb, var(--ot-amber) 40%, transparent);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: #92400e;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  text-decoration: none;
}

.seats__link:hover {
  background: color-mix(in srgb, var(--ot-amber) 14%, var(--ot-surface));
}

.seats__close {
  flex: none;
  display: grid;
  place-items: center;
  width: 26px;
  height: 26px;
  border: none;
  border-radius: 50%;
  background: transparent;
  color: var(--ot-text-faint);
  font-size: 11px;
  cursor: pointer;
}

.seats__close:hover {
  background: var(--ot-surface-3);
  color: var(--ot-text);
}

@media (max-width: 560px) {
  .seats {
    flex-wrap: wrap;
  }

  .seats__link {
    margin-inline-start: 27px;
  }
}

.board-loading {
  position: absolute;
  inset: 0;
  z-index: 5;
  display: grid;
  place-content: center;
  justify-items: center;
  gap: 12px;
  background: color-mix(in srgb, var(--ot-surface) 75%, transparent);
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.board-loading__spinner {
  width: 34px;
  height: 34px;
  border-radius: 50%;
  border: 3px solid var(--ot-surface-3);
  border-top-color: var(--ot-brand-500);
  animation: spin 800ms linear infinite;
}

.board__foot {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 10px 16px;
  border-top: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

/* ====================== Transitions ====================== */

.swap-enter-active,
.swap-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.swap-enter-from,
.swap-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity var(--ot-d-slow) var(--ot-ease);
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}

/* ====================== Responsive ====================== */

@media (max-width: 1280px) {
  .hero__stats {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .stat:nth-child(4) {
    border-inline-start: none;
  }

  .stat:nth-child(n + 4) {
    border-top: 1px solid var(--ot-border-soft);
  }
}

@media (max-width: 1100px) {
  .studio__grid {
    grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
  }

  .launch {
    grid-column: 1 / -1;
  }

  .hero__body {
    flex-wrap: wrap;
  }

  .hero__actions {
    width: 100%;
    justify-content: flex-end;
  }
}

@media (max-width: 720px) {
  .hero__cover {
    height: 92px;
  }

  .hero__body {
    flex-direction: column;
    align-items: center;
    padding: 0 16px 16px;
    text-align: center;
  }

  .hero__ring {
    width: 100px;
    height: 100px;
    margin-top: -50px;
  }

  .hero__text {
    padding-top: 0;
  }

  .hero__chips {
    justify-content: center;
  }

  .hero__actions {
    justify-content: center;
  }

  .hero__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .stat {
    padding: 12px 16px;
    border-inline-start: none;
    border-top: 1px solid var(--ot-border-soft);
  }

  .stat:nth-child(even) {
    border-inline-start: 1px solid var(--ot-border-soft);
  }

  .studio__grid {
    grid-template-columns: minmax(0, 1fr);
    padding: 16px;
  }

  .studio__head {
    padding: 16px 16px 0;
  }

  .tools__search {
    max-width: none;
  }

  .views__btn span {
    display: none;
  }
}
</style>
