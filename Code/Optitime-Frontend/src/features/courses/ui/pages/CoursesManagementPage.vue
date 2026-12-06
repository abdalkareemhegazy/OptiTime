<template>
  <AppShell :page-title="t('routes.coursesManagement')">
    <div class="cp">
      <!-- Hero -->
      <header class="ch">
        <div class="ch__cover" aria-hidden="true">
          <span class="ch__orb ch__orb--a"></span>
          <span class="ch__orb ch__orb--b"></span>
          <span class="ch__mesh"></span>
        </div>

        <div class="ch__body">
          <!-- A stack of books, in three dimensions -->
          <div class="ch__books" aria-hidden="true">
            <div class="ch__books-inner">
              <span class="ch__book ch__book--3"></span>
              <span class="ch__book ch__book--2"></span>
              <span class="ch__book ch__book--1"><span class="ch__ribbon"></span></span>
            </div>
          </div>

          <div class="ch__text">
            <h1 class="ch__title">{{ t(`${KEY}.title`) }}</h1>
            <p class="ch__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
            <p class="ch__semester">
              <i class="bi bi-calendar-range" aria-hidden="true"></i>
              {{
                currentSemester
                  ? t(`${KEY}.semester.label`, { name: currentSemester.name })
                  : t(`${KEY}.semester.none`)
              }}
            </p>
          </div>

          <div class="ch__actions">
            <AppActionButton
              v-if="can.create.value"
              icon="bi bi-plus-lg"
              variant="primary"
              @click="editor.openCreate()"
            >
              {{ t(`${KEY}.actions.newCourse`) }}
            </AppActionButton>
          </div>
        </div>

        <dl class="ch__stats">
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
            <dd
              class="stat__value"
              :class="[
                { 'stat__value--brand': index === 0 },
                stat.tone ? `stat__value--${stat.tone}` : '',
              ]"
            >
              <AppCountUp :delay="index * 80" :value="stat.value" />
              <small v-if="stat.note">{{ stat.note }}</small>
            </dd>
          </div>
        </dl>
      </header>

      <!-- Courses on this semester's list that the generator will leave out -->
      <button
        v-if="totals.blockedOffered > 0 && state !== 'blocked'"
        type="button"
        class="alarm"
        @click="state = 'blocked'"
      >
        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
        <span class="alarm__text">
          <strong>{{ t(`${KEY}.alarm.title`, { count: totals.blockedOffered }) }}</strong>
          <span>{{ t(`${KEY}.alarm.text`) }}</span>
        </span>
        <span class="alarm__cta">{{ t(`${KEY}.alarm.show`) }}</span>
      </button>

      <!-- Filters -->
      <div class="cbar">
        <div class="cbar__chips" role="group" :aria-label="t(`${KEY}.filters.label`)">
          <button
            v-for="option in STATE_FILTERS"
            :key="option"
            type="button"
            class="chip"
            :class="{ 'is-on': state === option }"
            :aria-pressed="state === option ? 'true' : 'false'"
            @click="state = option"
          >
            {{ t(`${KEY}.filters.${option}`) }}
            <span class="chip__count">{{ filterCount(option) }}</span>
          </button>
        </div>

        <label v-if="places.faculties.length > 1" class="cbar__select">
          <span class="visually-hidden">{{ t(`${KEY}.filters.faculty`) }}</span>
          <i class="bi bi-bank" aria-hidden="true"></i>
          <select v-model="faculty" :aria-label="t(`${KEY}.filters.faculty`)">
            <option value="">{{ t(`${KEY}.filters.allFaculties`) }}</option>
            <option v-for="option in places.faculties" :key="option.id" :value="option.id">
              {{ option.label }} ({{ option.count }})
            </option>
          </select>
          <i class="bi bi-chevron-down cbar__chev" aria-hidden="true"></i>
        </label>

        <label v-if="places.departments.length > 1" class="cbar__select">
          <span class="visually-hidden">{{ t(`${KEY}.filters.department`) }}</span>
          <i class="bi bi-diagram-3" aria-hidden="true"></i>
          <select v-model="department" :aria-label="t(`${KEY}.filters.department`)">
            <option value="">{{ t(`${KEY}.filters.allDepartments`) }}</option>
            <option v-for="option in places.departments" :key="option.id" :value="option.id">
              {{ option.label }} ({{ option.count }})
            </option>
          </select>
          <i class="bi bi-chevron-down cbar__chev" aria-hidden="true"></i>
        </label>

        <label class="cbar__select">
          <span class="visually-hidden">{{ t(`${KEY}.filters.kind`) }}</span>
          <i class="bi bi-layers" aria-hidden="true"></i>
          <select v-model="kind" :aria-label="t(`${KEY}.filters.kind`)">
            <option v-for="option in KIND_FILTERS" :key="option" :value="option">
              {{ t(`${KEY}.filters.kind_${option || 'all'}`) }}
            </option>
          </select>
          <i class="bi bi-chevron-down cbar__chev" aria-hidden="true"></i>
        </label>

        <label class="cbar__select">
          <span class="visually-hidden">{{ t(`${KEY}.sort.label`) }}</span>
          <i class="bi bi-sort-down" aria-hidden="true"></i>
          <select v-model="sort" :aria-label="t(`${KEY}.sort.label`)">
            <option v-for="option in SORTS" :key="option" :value="option">
              {{ t(`${KEY}.sort.${option}`) }}
            </option>
          </select>
          <i class="bi bi-chevron-down cbar__chev" aria-hidden="true"></i>
        </label>

        <label class="cbar__search">
          <i class="bi bi-search" aria-hidden="true"></i>
          <input
            v-model="search"
            type="search"
            spellcheck="false"
            :placeholder="t(`${KEY}.search.placeholder`)"
            :aria-label="t(`${KEY}.search.placeholder`)"
          />
          <button
            v-if="search"
            type="button"
            class="cbar__clear"
            :aria-label="t(`${KEY}.search.clear`)"
            @click="search = ''"
          >
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </label>
      </div>

      <!-- Catalogue -->
      <transition name="swap" mode="out-in">
        <section v-if="!can.view.value" key="forbidden" class="cempty">
          <span class="cempty__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
          <h2 class="cempty__title">{{ t(`${KEY}.empty.forbiddenTitle`) }}</h2>
          <p class="cempty__text">{{ t(`${KEY}.empty.forbiddenText`) }}</p>
        </section>

        <div v-else-if="!initialized && loading" key="loading" class="cgrid" aria-busy="true">
          <div v-for="n in 6" :key="n" class="skel" :style="{ '--i': n }">
            <span class="skel__block skel__block--code"></span>
            <span class="skel__block skel__block--title"></span>
            <span class="skel__block skel__block--sub"></span>
            <span class="skel__block skel__block--row"></span>
            <span class="skel__block skel__block--row"></span>
          </div>
        </div>

        <section v-else-if="loadError && !views.length" key="error" class="cempty">
          <span class="cempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
          <h2 class="cempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
          <p class="cempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
          <AppActionButton icon="bi bi-arrow-clockwise" :loading="loading" @click="refresh">
            {{ t(`${KEY}.empty.retry`) }}
          </AppActionButton>
        </section>

        <div v-else-if="visible.length" key="list" class="clist">
          <ul class="cgrid">
            <CourseCard
              v-for="(view, index) in pageItems"
              :key="view.id"
              :can-delete="can.delete.value"
              :can-toggle="can.update.value"
              :index="index"
              :semester-ready="Boolean(currentSemester)"
              :toggling="store.isCourseToggleInFlight(view.id)"
              :view="view"
              @delete="requestDelete(view)"
              @open="editor.openCourse(view)"
              @toggle-offering="toggleOffering(view)"
            />
          </ul>

          <AppPagination
            :from="from"
            :page="page"
            :page-size="pageSize"
            :to="to"
            :total="total"
            @update:page="setPage"
            @update:page-size="setPageSize"
          />
        </div>

        <section v-else key="empty" class="cempty">
          <span class="cempty__icon" :class="{ 'cempty__icon--brand': !filtered }">
            <i :class="filtered ? 'bi bi-search' : 'bi bi-journals'" aria-hidden="true"></i>
          </span>
          <h2 class="cempty__title">
            {{ filtered ? t(`${KEY}.empty.searchTitle`) : t(`${KEY}.empty.noneTitle`) }}
          </h2>
          <p class="cempty__text">
            {{ filtered ? t(`${KEY}.empty.searchText`) : t(`${KEY}.empty.noneText`) }}
          </p>
          <AppActionButton v-if="filtered" icon="bi bi-x-lg" @click="clearFilters">
            {{ t(`${KEY}.empty.clearFilters`) }}
          </AppActionButton>
          <AppActionButton
            v-else-if="can.create.value"
            icon="bi bi-plus-lg"
            variant="primary"
            @click="editor.openCreate()"
          >
            {{ t(`${KEY}.actions.newCourse`) }}
          </AppActionButton>
        </section>
      </transition>
    </div>

    <CourseEditor :editor="editor" :faculties="faculties" :instructor-index="instructorIndex" />

    <CourseDeleteDialog
      :busy="deleting"
      :error="deleteError"
      :refusal="deleteRefusal"
      :target="pendingDelete"
      @cancel="pendingDelete = null"
      @confirm="confirmDelete"
    />
  </AppShell>
</template>

<script setup>
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppPagination from '@/components/common/AppPagination.vue'
import AppShell from '@/components/layout/AppShell.vue'
import { usePagination } from '@/lib/usePagination'
import { courseErrorKey, dependentsFrom } from '@/features/courses/lib/courseErrors'
import { useCourseEditor } from '@/features/courses/model/composables/useCourseEditor'
import { useCoursesManagementPage } from '@/features/courses/model/composables/useCoursesManagementPage'
import { useCoursesStore } from '@/features/courses/model/stores/courses.store'
import CourseCard from '@/features/courses/ui/components/CourseCard.vue'
import CourseDeleteDialog from '@/features/courses/ui/components/CourseDeleteDialog.vue'
import CourseEditor from '@/features/courses/ui/components/CourseEditor.vue'

const KEY = 'pages.coursesManagement'
const STATE_FILTERS = ['all', 'ready', 'blocked', 'notOffered']
const KIND_FILTERS = ['', 'lab', 'roomOnly']
const SORTS = ['code', 'name', 'attention', 'weekly', 'sections']
const PAGE_SIZE = 24

const { t } = useI18n()
const toast = useToast()
const store = useCoursesStore()

const {
  initialized,
  loading,
  loadError,
  refresh,
  courses,
  faculties,
  currentSemester,
  departmentIndex,
  instructorIndex,
  roomFit,
  views,
  visible,
  totals,
  places,
  search,
  state,
  kind,
  faculty,
  department,
  sort,
  filtered,
  clearFilters,
  can,
} = useCoursesManagementPage()

const editor = useCourseEditor({
  courses,
  faculties,
  departmentIndex,
  instructorIndex,
  roomFit,
  canUpdate: can.update,
})

const statCells = computed(() => [
  {
    key: 'courses',
    icon: 'bi bi-journals',
    label: t(`${KEY}.stats.courses`),
    value: totals.value.all,
    note: t(`${KEY}.stats.sectionsNote`, { count: totals.value.sections }),
  },
  {
    key: 'offered',
    icon: 'bi bi-calendar-check',
    label: t(`${KEY}.stats.offered`),
    value: totals.value.offered,
    // Every course not running this semester, blocked or not; the filter chip
    // of the same name only holds the ones with nothing else wrong.
    note: t(`${KEY}.stats.notOfferedNote`, { count: totals.value.all - totals.value.offered }),
  },
  {
    key: 'weekly',
    icon: 'bi bi-calendar2-week',
    label: t(`${KEY}.stats.weekly`),
    value: totals.value.weeklySessions,
    note: t(`${KEY}.stats.weeklyNote`),
  },
  {
    key: 'blocked',
    icon: 'bi bi-exclamation-octagon',
    label: t(`${KEY}.stats.blocked`),
    value: totals.value.blockedOffered,
    tone: totals.value.blockedOffered ? 'danger' : '',
  },
])

function filterCount(option) {
  return {
    all: totals.value.all,
    ready: totals.value.ready,
    blocked: totals.value.blocked,
    notOffered: totals.value.notOffered,
  }[option]
}

/* ---- One page of courses at a time ------------------------------------------------------ */

const { page, pageSize, total, from, to, pageItems, setPage, setPageSize, reset } = usePagination(
  () => visible.value,
  { pageSize: PAGE_SIZE, storageKey: 'courses' },
)

watch([search, state, kind, faculty, department, sort], reset)

/* ---- Offering a course this semester ------------------------------------------------------ */

async function toggleOffering(view) {
  if (!can.update.value) return
  try {
    const updated = await store.toggleCourseActivation(view.id)
    if (!updated) return
    toast.success(
      t(`${KEY}.toasts.${updated.is_active ? 'offered' : 'withdrawn'}`, { course: view.code }),
    )
  } catch (error) {
    toast.error(t(courseErrorKey(error, 'offering')))
  }
}

/* ---- Delete -------------------------------------------------------------------------------- */

const pendingDelete = ref(null)
const deleting = ref(false)
const deleteError = ref('')
const deleteRefusal = ref(null)

function requestDelete(view) {
  pendingDelete.value = view
  deleteError.value = ''
  deleteRefusal.value = null
}

async function confirmDelete() {
  if (!pendingDelete.value || deleting.value) return
  deleting.value = true
  deleteError.value = ''
  try {
    const removed = await store.removeCourse(pendingDelete.value.id)
    toast.success(t(`${KEY}.toasts.deleted`))
    if (removed > 0) toast.info(t(`${KEY}.toasts.draftLecturesRemoved`, { count: removed }))
    pendingDelete.value = null
    // Other courses listed it among their prerequisites; their counts change.
    refresh()
  } catch (error) {
    // The server refuses while lectures, marks or dependent courses remain.
    deleteRefusal.value = dependentsFrom(error)
    deleteError.value = t(courseErrorKey(error, 'delete'))
  } finally {
    deleting.value = false
  }
}
</script>

<style scoped>
.cp {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

/* ---- Hero ------------------------------------------------------------------------------- */

.ch {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #f0f9ff, #e0f2fe 58%, #bae6fd);
  box-shadow: var(--ot-shadow-sm);
}

.ch__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.ch__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(8px);
}

.ch__orb--a {
  inset-block-start: -110px;
  inset-inline-end: -60px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(2, 132, 199, 0.28), transparent 70%);
  animation: drift 13s var(--ot-ease-in-out) infinite;
}

.ch__orb--b {
  inset-block-end: -140px;
  inset-inline-start: 12%;
  width: 250px;
  height: 250px;
  background: radial-gradient(circle at 60% 40%, rgba(124, 58, 237, 0.14), transparent 70%);
  animation: drift 17s var(--ot-ease-in-out) infinite reverse;
}

@keyframes drift {
  50% {
    transform: translate3d(-22px, 16px, 0) scale(1.08);
  }
}

.ch__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #0369a1 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #0369a1 8%, transparent) 1px, transparent 1px);
  background-size: 30px 30px;
  mask-image: radial-gradient(circle at 85% 6%, #000, transparent 70%);
}

.ch__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

/* ---- The book stack, in three dimensions ------------------------------------------------- */

.ch__books {
  flex: none;
  width: 96px;
  height: 82px;
  perspective: 640px;
}

.ch__books-inner {
  position: relative;
  width: 100%;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(58deg) rotateZ(-40deg);
  animation: books-in 900ms var(--ot-ease-out) backwards;
}

@keyframes books-in {
  from {
    opacity: 0;
    transform: rotateX(58deg) rotateZ(-40deg) translateZ(-44px);
  }
}

/* Centred with inset and auto margins, so the stack sits right in both directions. */
.ch__book {
  position: absolute;
  inset: 0;
  margin: auto;
  width: 70px;
  height: 50px;
  border-radius: 5px;
  box-shadow:
    inset 6px 0 0 color-mix(in srgb, #000 16%, transparent),
    0 12px 24px rgba(8, 47, 73, 0.24);
}

.ch__book--3 {
  background: linear-gradient(135deg, #7dd3fc, #0284c7);
  transform: translateZ(0) rotate(-4deg);
}

.ch__book--2 {
  background: linear-gradient(135deg, #c4b5fd, #7c3aed);
  transform: translateZ(12px) rotate(6deg);
}

.ch__book--1 {
  background: linear-gradient(135deg, #fde68a, #d97706);
  transform: translateZ(24px) rotate(-1deg);
  animation: book-lift 6s var(--ot-ease-in-out) infinite;
}

@keyframes book-lift {
  50% {
    transform: translateZ(32px) rotate(-1deg);
  }
}

.ch__ribbon {
  position: absolute;
  inset-block-start: 0;
  inset-inline-start: 44px;
  width: 7px;
  height: 30px;
  border-radius: 0 0 2px 2px;
  background: #be123c;
}

.ch__text {
  flex: 1;
  min-width: 0;
}

.ch__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 900;
  color: #082f49;
  letter-spacing: -0.01em;
}

.ch__subtitle {
  margin: 5px 0 0;
  max-width: 64ch;
  font-size: var(--ot-t-sm);
  color: #075985;
  line-height: 1.6;
}

.ch__semester {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  margin: 8px 0 0;
  padding: 3px 10px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #fff 62%, transparent);
  color: #0369a1;
  font-size: var(--ot-t-xs);
  font-weight: 800;
}

.ch__actions {
  flex: none;
}

/* ---- Stats ---------------------------------------------------------------------------------- */

.ch__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #0369a1 14%, transparent);
  background: color-mix(in srgb, #0369a1 14%, transparent);
}

.stat {
  padding: 13px 20px;
  background: color-mix(in srgb, #f0f9ff 78%, transparent);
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
  color: #0369a1;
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
  color: #082f49;
  font-variant-numeric: tabular-nums;
}

.stat__value--brand {
  color: #0369a1;
}

.stat__value--danger {
  color: #be123c;
}

.stat__value small {
  font-size: 0.64rem;
  font-weight: 700;
  color: #0369a1;
  opacity: 0.85;
}

@media (max-width: 900px) {
  .ch__body {
    flex-wrap: wrap;
  }

  .ch__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 560px) {
  .ch__body {
    padding: 18px;
  }

  .ch__books {
    display: none;
  }

  .ch__actions {
    width: 100%;
  }

  .stat {
    padding: 11px 14px;
  }
}

/* ---- Alarm ----------------------------------------------------------------------------------- */

.alarm {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  padding: 12px 18px;
  border: 1px solid color-mix(in srgb, var(--ot-danger) 30%, transparent);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-danger) 7%, var(--ot-surface));
  color: #be123c;
  text-align: start;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease-spring);
  animation: alarm-in 460ms var(--ot-ease-out) backwards;
}

@keyframes alarm-in {
  from {
    opacity: 0;
    transform: translateY(-6px);
  }
}

.alarm:hover {
  background: color-mix(in srgb, var(--ot-danger) 11%, var(--ot-surface));
  transform: translateY(-1px);
}

.alarm:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.alarm > i {
  flex: none;
  font-size: 17px;
}

.alarm__text {
  flex: 1;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  min-width: 0;
}

.alarm__text strong {
  font-size: var(--ot-t-sm);
  font-weight: 800;
}

.alarm__text span {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.alarm__cta {
  flex: none;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  text-decoration: underline;
}

@media (max-width: 560px) {
  .alarm {
    flex-wrap: wrap;
  }

  .alarm__cta {
    margin-inline-start: 29px;
  }
}

/* ---- Filter bar -------------------------------------------------------------------------------- */

.cbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.cbar__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  min-width: 0;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  height: 34px;
  padding: 0 13px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-xs);
  font-weight: 700;
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.chip:hover {
  border-color: color-mix(in srgb, #0284c7 45%, var(--ot-border));
  color: var(--ot-text);
}

.chip.is-on {
  border-color: transparent;
  background: #0369a1;
  color: #fff;
}

.chip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.chip__count {
  min-width: 19px;
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-text) 9%, transparent);
  font-size: 0.62rem;
  font-weight: 800;
  text-align: center;
}

.chip.is-on .chip__count {
  background: color-mix(in srgb, #fff 26%, transparent);
}

.cbar__select {
  position: relative;
  display: flex;
  align-items: center;
  max-width: 100%;
  height: 34px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.cbar__select:focus-within {
  border-color: #0284c7;
  box-shadow: 0 0 0 3px color-mix(in srgb, #0284c7 17%, transparent);
}

.cbar__select > i:first-of-type {
  position: absolute;
  inset-inline-start: 12px;
  color: var(--ot-text-faint);
  font-size: 12px;
  pointer-events: none;
}

.cbar__select select {
  height: 100%;
  max-width: 220px;
  min-width: 0;
  padding-inline: 32px;
  border: none;
  border-radius: inherit;
  background: none;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
}

.cbar__select select:focus {
  outline: none;
}

.cbar__chev {
  position: absolute;
  inset-inline-end: 11px;
  color: var(--ot-text-faint);
  font-size: 10px;
  pointer-events: none;
}

.cbar__search {
  position: relative;
  display: flex;
  align-items: center;
  flex: 1;
  min-width: min(200px, 100%);
  height: 34px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.cbar__search:focus-within {
  border-color: #0284c7;
  box-shadow: 0 0 0 3px color-mix(in srgb, #0284c7 17%, transparent);
}

.cbar__search > i {
  position: absolute;
  inset-inline-start: 13px;
  color: var(--ot-text-faint);
  font-size: 12px;
  pointer-events: none;
}

.cbar__search input {
  width: 100%;
  height: 100%;
  padding-inline: 34px;
  border: none;
  border-radius: inherit;
  background: none;
  font: inherit;
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
}

.cbar__search input:focus {
  outline: none;
}

.cbar__search input::-webkit-search-cancel-button {
  display: none;
}

.cbar__clear {
  position: absolute;
  inset-inline-end: 8px;
  display: grid;
  place-items: center;
  width: 22px;
  height: 22px;
  border: none;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 9px;
  cursor: pointer;
}

.cbar__clear:hover {
  background: var(--ot-border);
  color: var(--ot-text);
}

/* ---- Course grid ----------------------------------------------------------------------------- */

.clist {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.cgrid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(320px, 100%), 1fr));
  gap: 14px;
  margin: 0;
  padding: 0;
  list-style: none;
}

/* ---- Loading skeleton ------------------------------------------------------------------------- */

.skel {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 9px;
  padding: 16px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  animation: fade-in 400ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 60ms);
}

@keyframes fade-in {
  from {
    opacity: 0;
  }
}

.skel__block {
  border-radius: 6px;
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 25%,
    color-mix(in srgb, var(--ot-surface-3) 55%, #fff) 37%,
    var(--ot-surface-3) 63%
  );
  background-size: 400% 100%;
  animation: shimmer 1.5s var(--ot-ease-in-out) infinite;
}

@keyframes shimmer {
  from {
    background-position: 100% 0;
  }
  to {
    background-position: 0 0;
  }
}

.skel__block--code {
  width: 64px;
  height: 20px;
}

.skel__block--title {
  width: 70%;
  height: 12px;
}

.skel__block--sub {
  width: 45%;
  height: 9px;
}

.skel__block--row {
  width: 100%;
  height: 30px;
}

/* ---- Empty, error, no access ------------------------------------------------------------------- */

.cempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
}

.cempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.cempty__icon--brand {
  background: color-mix(in srgb, #0284c7 13%, transparent);
  color: #0369a1;
}

.cempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.cempty__text {
  margin: 0 0 6px;
  max-width: 46ch;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.6;
}

/* ---- Motion ------------------------------------------------------------------------------------ */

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
  .ch__orb,
  .ch__books-inner,
  .ch__book--1,
  .skel__block {
    animation: none;
  }
}
</style>
