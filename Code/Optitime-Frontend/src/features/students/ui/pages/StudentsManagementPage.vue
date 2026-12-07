<template>
  <AppShell :page-title="t('routes.studentsManagement')">
    <div class="sp">
      <!-- Hero -->
      <header class="sh">
        <div class="sh__cover" aria-hidden="true">
          <span class="sh__orb sh__orb--a"></span>
          <span class="sh__orb sh__orb--b"></span>
          <span class="sh__mesh"></span>
        </div>

        <div class="sh__body">
          <!-- A mortarboard, built in three dimensions -->
          <div class="sh__cap" aria-hidden="true">
            <div class="sh__cap-inner">
              <span class="sh__crown"></span>
              <span class="sh__board"></span>
              <span class="sh__tassel">
                <span class="sh__cord"></span>
                <span class="sh__knot"></span>
              </span>
            </div>
          </div>

          <div class="sh__text">
            <h1 class="sh__title">{{ t(`${KEY}.title`) }}</h1>
            <p class="sh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
          </div>

          <div class="sh__actions">
            <AppActionButton
              v-if="can.create.value"
              icon="bi bi-person-plus"
              variant="primary"
              @click="editor.openCreate()"
            >
              {{ t(`${KEY}.actions.newStudent`) }}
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
            <dd
              class="stat__value"
              :class="[
                { 'stat__value--brand': index === 0 },
                stat.tone ? `stat__value--${stat.tone}` : '',
              ]"
            >
              <AppCountUp :delay="index * 80" :suffix="stat.suffix || ''" :value="stat.value" />
              <small v-if="stat.note">{{ stat.note }}</small>
            </dd>
          </div>
        </dl>
      </header>

      <!-- A student the generator can never seat is a silent hole in every timetable -->
      <button
        v-if="totals.blocked > 0 && placement !== 'blocked'"
        type="button"
        class="alarm"
        @click="placement = 'blocked'"
      >
        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
        <span class="alarm__text">
          <strong>{{ t(`${KEY}.alarm.title`, { count: totals.blocked }) }}</strong>
          <span>{{ t(`${KEY}.alarm.text`) }}</span>
        </span>
        <span class="alarm__cta">{{ t(`${KEY}.alarm.show`) }}</span>
      </button>

      <!-- Everything is done but the record still says they are studying -->
      <button
        v-else-if="totals.finished > 0 && placement !== 'finished'"
        type="button"
        class="alarm alarm--good"
        @click="placement = 'finished'"
      >
        <i class="bi bi-patch-check-fill" aria-hidden="true"></i>
        <span class="alarm__text">
          <strong>{{ t(`${KEY}.finishedBanner.title`, { count: totals.finished }) }}</strong>
          <span>{{ t(`${KEY}.finishedBanner.text`) }}</span>
        </span>
        <span class="alarm__cta">{{ t(`${KEY}.alarm.show`) }}</span>
      </button>

      <!-- Which college? The boxes stand in for the list until one is picked. -->
      <transition name="swap" mode="out-in">
        <AppFacultyGateway
          v-if="showGateway"
          key="gate"
          :all-label="t('common.faculty.all')"
          :empty-label="t('common.faculty.none')"
          :extra-label="t(`${KEY}.gate.inactive`)"
          :groups="groups"
          icon="bi bi-mortarboard"
          shared-icon="bi bi-person-dash"
          :subtitle="t(`${KEY}.gate.subtitle`)"
          :title="t('common.faculty.pickTitle')"
          :unit="t(`${KEY}.gate.unit`)"
          @select="facultyId = $event"
        />

        <div v-else key="body" class="scoped">
          <button v-if="canGroupByFaculty" type="button" class="back" @click="facultyId = ''">
            <i
              class="bi"
              :class="isRtl ? 'bi-arrow-right' : 'bi-arrow-left'"
              aria-hidden="true"
            ></i>
            {{ t('common.faculty.back') }}
            <span v-if="scopeName" class="back__now">{{ scopeName }}</span>
          </button>

          <!-- Filters -->
          <div class="sbar">
            <div class="sbar__chips" role="group" :aria-label="t(`${KEY}.filters.label`)">
              <button
                v-for="option in PLACEMENT_FILTERS"
                :key="option"
                type="button"
                class="chip"
                :class="{ 'is-on': placement === option }"
                :aria-pressed="placement === option ? 'true' : 'false'"
                @click="placement = option"
              >
                {{ t(`${KEY}.filters.${option}`) }}
                <span v-if="filterCount(option) !== null" class="chip__count">{{
                  filterCount(option)
                }}</span>
              </button>
            </div>

            <label v-if="departmentOptions.length > 1" class="sbar__select">
              <span class="visually-hidden">{{ t(`${KEY}.filters.department`) }}</span>
              <i class="bi bi-diagram-3" aria-hidden="true"></i>
              <select v-model="department" :aria-label="t(`${KEY}.filters.department`)">
                <option value="">{{ t(`${KEY}.filters.allDepartments`) }}</option>
                <option v-for="option in departmentOptions" :key="option.id" :value="option.id">
                  {{ option.label }} ({{ option.count }})
                </option>
              </select>
              <i class="bi bi-chevron-down sbar__chev" aria-hidden="true"></i>
            </label>

            <label v-if="years.length > 1" class="sbar__select sbar__select--tight">
              <span class="visually-hidden">{{ t(`${KEY}.filters.year`) }}</span>
              <i class="bi bi-layers" aria-hidden="true"></i>
              <select v-model="year" :aria-label="t(`${KEY}.filters.year`)">
                <option value="">{{ t(`${KEY}.filters.allYears`) }}</option>
                <option v-for="option in years" :key="option" :value="option">
                  {{ t(`${KEY}.row.year`, { count: option }) }}
                </option>
              </select>
              <i class="bi bi-chevron-down sbar__chev" aria-hidden="true"></i>
            </label>

            <label class="sbar__select">
              <span class="visually-hidden">{{ t(`${KEY}.filters.status`) }}</span>
              <i class="bi bi-mortarboard" aria-hidden="true"></i>
              <select v-model="status" :aria-label="t(`${KEY}.filters.status`)">
                <option v-for="option in STATUS_FILTERS" :key="option" :value="option">
                  {{ t(`${KEY}.filters.status_${option}`) }}
                </option>
              </select>
              <i class="bi bi-chevron-down sbar__chev" aria-hidden="true"></i>
            </label>

            <label class="sbar__select">
              <span class="visually-hidden">{{ t(`${KEY}.sort.label`) }}</span>
              <i class="bi bi-sort-down" aria-hidden="true"></i>
              <select v-model="sort" :aria-label="t(`${KEY}.sort.label`)">
                <option v-for="option in SORTS" :key="option" :value="option">
                  {{ t(`${KEY}.sort.${option}`) }}
                </option>
              </select>
              <i class="bi bi-chevron-down sbar__chev" aria-hidden="true"></i>
            </label>

            <label class="sbar__search">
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
                class="sbar__clear"
                :aria-label="t(`${KEY}.search.clear`)"
                @click="search = ''"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </label>
          </div>

          <!-- Directory -->
          <transition name="swap" mode="out-in">
            <div v-if="!initialized && loading" key="loading" class="sdir" aria-busy="true">
              <div v-for="n in 6" :key="n" class="skel" :style="{ '--i': n }">
                <span class="skel__block skel__block--avatar"></span>
                <span class="skel__lines">
                  <span class="skel__block skel__block--title"></span>
                  <span class="skel__block skel__block--sub"></span>
                </span>
                <span class="skel__block skel__block--ring"></span>
              </div>
            </div>

            <section v-else-if="loadError && !views.length" key="error" class="sempty">
              <span class="sempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
              <h2 class="sempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
              <p class="sempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
              <AppActionButton icon="bi bi-arrow-clockwise" :loading="loading" @click="refresh">
                {{ t(`${KEY}.empty.retry`) }}
              </AppActionButton>
            </section>

            <div v-else-if="visible.length" key="list" class="sdir">
              <header class="sdir__head">
                <span class="sdir__head-cell sdir__head-cell--person">{{
                  t(`${KEY}.table.student`)
                }}</span>
                <span class="sdir__head-cell">{{ t(`${KEY}.table.department`) }}</span>
                <span class="sdir__head-cell">{{ t(`${KEY}.table.progress`) }}</span>
                <span class="sdir__head-cell">{{ t(`${KEY}.table.year`) }}</span>
                <span class="sdir__head-cell">{{ t(`${KEY}.table.standing`) }}</span>
              </header>

              <ul class="sdir__list">
                <StudentRow
                  v-for="(view, index) in pageItems"
                  :key="view.id"
                  :can-delete="can.delete.value"
                  :index="index"
                  :view="view"
                  @delete="requestDelete(view)"
                  @open="editor.openStudent(view)"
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

            <section v-else key="empty" class="sempty">
              <span class="sempty__icon" :class="{ 'sempty__icon--brand': !filtered }">
                <i :class="filtered ? 'bi bi-search' : 'bi bi-mortarboard'" aria-hidden="true"></i>
              </span>
              <h2 class="sempty__title">
                {{ filtered ? t(`${KEY}.empty.searchTitle`) : t(`${KEY}.empty.noneTitle`) }}
              </h2>
              <p class="sempty__text">
                {{ filtered ? t(`${KEY}.empty.searchText`) : t(`${KEY}.empty.noneText`) }}
              </p>
              <AppActionButton v-if="filtered" icon="bi bi-x-lg" @click="clearFilters">
                {{ t(`${KEY}.empty.clearFilters`) }}
              </AppActionButton>
              <AppActionButton
                v-else-if="can.create.value"
                icon="bi bi-person-plus"
                variant="primary"
                @click="editor.openCreate()"
              >
                {{ t(`${KEY}.actions.newStudent`) }}
              </AppActionButton>
            </section>
          </transition>
        </div>
      </transition>
    </div>

    <StudentEditor :editor="editor" :faculties="faculties" />

    <StudentDeleteDialog
      :busy="deleting"
      :error="deleteError"
      :graded="deleteGraded"
      :sessions="deleteSessions"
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
import AppFacultyGateway from '@/components/common/AppFacultyGateway.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppPagination from '@/components/common/AppPagination.vue'
import AppShell from '@/components/layout/AppShell.vue'
import { usePagination } from '@/lib/usePagination'
import { gradeRecordFrom, studentErrorKey } from '@/features/students/lib/studentErrors'
import { useStudentEditor } from '@/features/students/model/composables/useStudentEditor'
import { useStudentsManagementPage } from '@/features/students/model/composables/useStudentsManagementPage'
import { useStudentsStore } from '@/features/students/model/stores/students.store'
import StudentDeleteDialog from '@/features/students/ui/components/StudentDeleteDialog.vue'
import StudentEditor from '@/features/students/ui/components/StudentEditor.vue'
import StudentRow from '@/features/students/ui/components/StudentRow.vue'

const KEY = 'pages.studentsManagement'
const PLACEMENT_FILTERS = ['all', 'ready', 'blocked', 'graduating', 'finished']
const STATUS_FILTERS = ['all', 'regular', 'suspended', 'graduated', 'inactive']
const SORTS = ['name', 'progress', 'behind', 'year', 'hours', 'number']
const PAGE_SIZE = 25

const { t, locale } = useI18n()
const isRtl = computed(() => locale.value === 'ar')
const toast = useToast()
const store = useStudentsStore()

const {
  initialized,
  facultyId,
  canGroupByFaculty,
  groups,
  loading,
  loadError,
  refresh,
  faculties,
  views,
  visible,
  totals,
  years,
  search,
  status,
  placement,
  department,
  departmentOptions,
  year,
  sort,
  filtered,
  clearFilters,
  can,
} = useStudentsManagementPage()

/** The boxes stand in for the list until a college is picked. */
// A search looks across the whole university: with words in the box the
// college picker steps aside, or a result handed over from the top bar would
// land on the picker and look like nothing was found.
const showGateway = computed(
  () => canGroupByFaculty.value && !facultyId.value && !search.value.trim(),
)
const scopeName = computed(
  () => groups.value.find((group) => group.id === facultyId.value)?.name ?? '',
)

const editor = useStudentEditor({ faculties, canUpdate: can.update })

const statCells = computed(() => [
  {
    key: 'all',
    icon: 'bi bi-mortarboard',
    label: t(`${KEY}.stats.students`),
    value: totals.value.all,
    note: t(`${KEY}.stats.regular`, { count: totals.value.regular }),
  },
  {
    key: 'ready',
    icon: 'bi bi-check2-circle',
    label: t(`${KEY}.stats.ready`),
    value: totals.value.ready,
    note: t(`${KEY}.stats.seats`, { count: totals.value.seats }),
  },
  {
    key: 'progress',
    icon: 'bi bi-graph-up-arrow',
    label: t(`${KEY}.stats.averageProgress`),
    value: totals.value.averageProgress,
    suffix: '%',
  },
  {
    key: 'blocked',
    icon: 'bi bi-exclamation-octagon',
    label: t(`${KEY}.stats.blocked`),
    value: totals.value.blocked,
    tone: totals.value.blocked ? 'danger' : '',
  },
])

function filterCount(option) {
  const counts = {
    all: totals.value.all,
    ready: totals.value.ready,
    blocked: totals.value.blocked,
    graduating: totals.value.graduating,
    finished: totals.value.finished,
  }
  return counts[option] ?? null
}

/* ---- One page of students at a time ------------------------------------------------- */

const { page, pageSize, total, from, to, pageItems, setPage, setPageSize, reset } = usePagination(
  () => visible.value,
  { pageSize: PAGE_SIZE, storageKey: 'students' },
)

watch([search, status, placement, department, year, sort], reset)

/* ---- Delete -------------------------------------------------------------------------- */

const pendingDelete = ref(null)
const deleting = ref(false)
const deleteError = ref('')
const deleteGraded = ref(0)
const deleteSessions = ref(0)

function requestDelete(view) {
  pendingDelete.value = view
  deleteError.value = ''
  deleteGraded.value = view.graded
  deleteSessions.value = view.sessions
}

async function confirmDelete() {
  if (!pendingDelete.value || deleting.value) return
  deleting.value = true
  deleteError.value = ''
  try {
    await store.removeStudent(pendingDelete.value.id)
    toast.success(t(`${KEY}.toasts.deleted`))
    pendingDelete.value = null
  } catch (error) {
    // The server refuses a student who has marks on record; say what they hold.
    const record = gradeRecordFrom(error)
    if (record) {
      deleteGraded.value = record.graded
      deleteSessions.value = record.sessions
    }
    deleteError.value = t(studentErrorKey(error, 'delete'))
  } finally {
    deleting.value = false
  }
}
</script>

<style scoped>
/* ---- One college's people, and the way back out ------------------------ */

.scoped {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: var(--ot-s-4, 16px);
}

.back {
  justify-self: start;
  display: inline-flex;
  align-items: center;
  gap: 0.45rem;
  padding: 0.45rem 0.9rem;
  border: 1px solid var(--ot-border, #e7e9f6);
  border-radius: var(--ot-r-pill, 999px);
  background: var(--ot-surface, #fff);
  color: var(--ot-text-muted, #5b6081);
  font: inherit;
  font-size: 0.8rem;
  font-weight: 600;
  cursor: pointer;
  transition:
    color 0.18s ease,
    border-color 0.18s ease,
    box-shadow 0.18s ease;
}

.back:hover,
.back:focus-visible {
  color: var(--ot-brand-600, #5a43f0);
  border-color: var(--ot-brand-300, #a1a5ff);
  box-shadow: var(--ot-shadow-sm);
  outline: none;
}

.back__now {
  padding: 0.05rem 0.5rem;
  border-radius: var(--ot-r-pill, 999px);
  background: var(--ot-brand-50, #eef0ff);
  color: var(--ot-brand-700, #4a32cf);
  font-size: 0.74rem;
  font-weight: 700;
  overflow-wrap: anywhere;
}

.sp {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

/* ---- Hero ------------------------------------------------------------------------- */

.sh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #fffbeb, #fef3c7 58%, #fde68a);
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
  inset-block-start: -110px;
  inset-inline-end: -60px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(217, 119, 6, 0.3), transparent 70%);
  animation: drift 13s var(--ot-ease-in-out) infinite;
}

.sh__orb--b {
  inset-block-end: -140px;
  inset-inline-start: 12%;
  width: 250px;
  height: 250px;
  background: radial-gradient(circle at 60% 40%, rgba(124, 58, 237, 0.18), transparent 70%);
  animation: drift 17s var(--ot-ease-in-out) infinite reverse;
}

@keyframes drift {
  50% {
    transform: translate3d(-22px, 16px, 0) scale(1.08);
  }
}

.sh__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #b45309 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #b45309 8%, transparent) 1px, transparent 1px);
  background-size: 30px 30px;
  mask-image: radial-gradient(circle at 85% 6%, #000, transparent 70%);
}

.sh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

/* ---- The mortarboard, in three dimensions ------------------------------------------- */

.sh__cap {
  flex: none;
  width: 86px;
  height: 72px;
  perspective: 620px;
}

.sh__cap-inner {
  position: relative;
  width: 100%;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(56deg) rotateZ(-38deg);
  animation: cap-in 900ms var(--ot-ease-out) backwards;
}

@keyframes cap-in {
  from {
    opacity: 0;
    transform: rotateX(56deg) rotateZ(-38deg) translateZ(-40px);
  }
}

/* The head-hugging crown, under the board. */
.sh__crown {
  position: absolute;
  inset-inline-start: 50%;
  inset-block-start: 50%;
  width: 34px;
  height: 34px;
  margin: -17px 0 0 -17px;
  border-radius: 7px;
  background: linear-gradient(145deg, #b45309, #78350f);
  transform: translateZ(-11px);
  box-shadow: 0 10px 22px rgba(120, 53, 15, 0.32);
}

/* The flat square board on top. */
.sh__board {
  position: absolute;
  inset-inline-start: 50%;
  inset-block-start: 50%;
  width: 74px;
  height: 74px;
  margin: -37px 0 0 -37px;
  border-radius: 5px;
  background: linear-gradient(135deg, #f59e0b, #b45309 60%, #92400e);
  box-shadow:
    0 2px 0 #78350f,
    0 16px 30px rgba(120, 53, 15, 0.34);
}

/* The tassel, hanging off one corner and swinging. */
.sh__tassel {
  position: absolute;
  inset-inline-start: 50%;
  inset-block-start: 50%;
  width: 2px;
  height: 30px;
  margin: -1px 0 0 -1px;
  transform-origin: top center;
  transform: translateZ(3px) rotate(18deg);
  animation: swing 4.2s var(--ot-ease-in-out) infinite;
}

@keyframes swing {
  0%,
  100% {
    transform: translateZ(3px) rotate(14deg);
  }
  50% {
    transform: translateZ(3px) rotate(30deg);
  }
}

.sh__cord {
  position: absolute;
  inset: 0;
  border-radius: 2px;
  background: linear-gradient(#fbbf24, #d97706);
}

.sh__knot {
  position: absolute;
  inset-block-end: -5px;
  inset-inline-start: -4px;
  width: 10px;
  height: 12px;
  border-radius: 0 0 5px 5px;
  background: linear-gradient(#f59e0b, #b45309);
}

.sh__text {
  flex: 1;
  min-width: 0;
}

.sh__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 900;
  color: #451a03;
  letter-spacing: -0.01em;
}

.sh__subtitle {
  margin: 5px 0 0;
  max-width: 62ch;
  font-size: var(--ot-t-sm);
  color: #78350f;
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
  border-top: 1px solid color-mix(in srgb, #b45309 14%, transparent);
  background: color-mix(in srgb, #b45309 14%, transparent);
}

.stat {
  padding: 13px 20px;
  background: color-mix(in srgb, #fffbeb 76%, transparent);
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
  color: #92400e;
}

.stat__label i {
  font-size: 11px;
}

.stat__value {
  display: flex;
  align-items: baseline;
  gap: 7px;
  margin: 3px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 900;
  color: #451a03;
  font-variant-numeric: tabular-nums;
}

.stat__value--brand {
  color: #b45309;
}

.stat__value--danger {
  color: #be123c;
}

.stat__value small {
  font-size: 0.64rem;
  font-weight: 700;
  color: #92400e;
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
  .sh__cap {
    display: none;
  }

  .sh__actions {
    width: 100%;
  }
}

/* ---- Alarm --------------------------------------------------------------------------- */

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

.alarm--good {
  border-color: color-mix(in srgb, var(--ot-emerald) 32%, transparent);
  background: color-mix(in srgb, var(--ot-emerald) 7%, var(--ot-surface));
  color: #047857;
}

.alarm--good:hover {
  background: color-mix(in srgb, var(--ot-emerald) 11%, var(--ot-surface));
}

.alarm > i {
  flex: none;
  font-size: 17px;
}

.alarm__text {
  flex: 1;
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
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

/* ---- Filter bar ----------------------------------------------------------------------- */

.sbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.sbar__chips {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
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
  border-color: color-mix(in srgb, var(--ot-amber) 45%, var(--ot-border));
  color: var(--ot-text);
}

.chip.is-on {
  border-color: transparent;
  background: #b45309;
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

.sbar__select {
  position: relative;
  display: flex;
  align-items: center;
  height: 34px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.sbar__select:focus-within {
  border-color: var(--ot-amber);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-amber) 17%, transparent);
}

.sbar__select > i:first-of-type {
  position: absolute;
  inset-inline-start: 12px;
  color: var(--ot-text-faint);
  font-size: 12px;
  pointer-events: none;
}

.sbar__select select {
  height: 100%;
  max-width: 220px;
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

.sbar__select--tight select {
  max-width: 140px;
}

.sbar__select select:focus {
  outline: none;
}

.sbar__chev {
  position: absolute;
  inset-inline-end: 11px;
  color: var(--ot-text-faint);
  font-size: 10px;
  pointer-events: none;
}

.sbar__search {
  position: relative;
  display: flex;
  align-items: center;
  flex: 1;
  min-width: 200px;
  height: 34px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.sbar__search:focus-within {
  border-color: var(--ot-amber);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-amber) 17%, transparent);
}

.sbar__search > i {
  position: absolute;
  inset-inline-start: 13px;
  color: var(--ot-text-faint);
  font-size: 12px;
  pointer-events: none;
}

.sbar__search input {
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

.sbar__search input:focus {
  outline: none;
}

.sbar__search input::-webkit-search-cancel-button {
  display: none;
}

.sbar__clear {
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

.sbar__clear:hover {
  background: var(--ot-border);
  color: var(--ot-text);
}

/* ---- Directory --------------------------------------------------------------------- */

.sdir {
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
}

.sdir__head {
  display: grid;
  grid-template-columns:
    44px minmax(180px, 1.8fr) minmax(120px, 1fr) minmax(160px, 1.4fr)
    minmax(78px, 0.6fr) minmax(120px, 1fr) auto;
  gap: 14px;
  padding: 10px 22px;
  background: var(--ot-surface-2);
  border-bottom: 1px solid var(--ot-border-soft);
}

/* The avatar column has no header, and the actions column needs none. */
.sdir__head-cell {
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.05em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.sdir__head-cell--person {
  grid-column: 2;
}

.sdir__list {
  margin: 0;
  padding: 0;
  list-style: none;
}

@media (max-width: 1240px) {
  .sdir__head {
    display: none;
  }
}

/* ---- Loading skeleton ---------------------------------------------------------------- */

.skel {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 14px 22px;
  border-top: 1px solid var(--ot-border-soft);
  animation: fade-in 400ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 60ms);
}

.skel:first-child {
  border-top: none;
}

@keyframes fade-in {
  from {
    opacity: 0;
  }
}

.skel__lines {
  flex: 1;
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 6px;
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

.skel__block--avatar {
  width: 38px;
  height: 38px;
  border-radius: 50%;
}

.skel__block--title {
  width: 42%;
  height: 11px;
}

.skel__block--sub {
  width: 62%;
  height: 9px;
}

.skel__block--ring {
  width: 38px;
  height: 38px;
  border-radius: 50%;
}

/* ---- Empty and error ------------------------------------------------------------------ */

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

.sempty__icon--brand {
  background: color-mix(in srgb, var(--ot-amber) 13%, transparent);
  color: #b45309;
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

/* ---- Motion ---------------------------------------------------------------------------- */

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
  .sh__cap-inner,
  .sh__tassel,
  .skel__block {
    animation: none;
  }
}
</style>
