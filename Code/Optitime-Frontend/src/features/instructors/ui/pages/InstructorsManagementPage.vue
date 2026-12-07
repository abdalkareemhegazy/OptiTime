<template>
  <AppShell :page-title="t('routes.instructorsManagement')">
    <div class="ip">
      <!-- Hero -->
      <header class="ih">
        <div class="ih__cover" aria-hidden="true">
          <span class="ih__orb ih__orb--a"></span>
          <span class="ih__orb ih__orb--b"></span>
          <span class="ih__orb ih__orb--c"></span>
          <span class="ih__mesh"></span>
        </div>

        <div class="ih__body">
          <!-- A teaching week, stacked in 3D -->
          <div class="ih__stack" aria-hidden="true">
            <div class="ih__stack-inner">
              <span class="ih__plate ih__plate--3"></span>
              <span class="ih__plate ih__plate--2"></span>
              <span class="ih__plate ih__plate--1">
                <i class="bi bi-person-video3 ih__face"></i>
              </span>
            </div>
          </div>

          <div class="ih__text">
            <h1 class="ih__title">{{ t(`${KEY}.title`) }}</h1>
            <p class="ih__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
          </div>

          <div class="ih__actions">
            <AppActionButton
              v-if="can.create.value"
              icon="bi bi-person-plus"
              variant="primary"
              @click="editor.openCreate()"
            >
              {{ t(`${KEY}.actions.newInstructor`) }}
            </AppActionButton>
          </div>
        </div>

        <dl class="ih__stats">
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

      <!-- An instructor booked past their maximum blocks every timetable -->
      <button
        v-if="totals.over > 0 && load !== 'over'"
        type="button"
        class="alarm"
        @click="load = 'over'"
      >
        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
        <span class="alarm__text">
          <strong>{{ t(`${KEY}.alarm.title`, { count: totals.over }) }}</strong>
          <span>{{ t(`${KEY}.alarm.text`) }}</span>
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
          icon="bi bi-person-video3"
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
          <div class="ibar">
            <div class="ibar__chips" role="group" :aria-label="t(`${KEY}.filters.label`)">
              <button
                v-for="option in LOAD_FILTERS"
                :key="option"
                type="button"
                class="chip"
                :class="{ 'is-on': load === option }"
                :aria-pressed="load === option ? 'true' : 'false'"
                @click="load = option"
              >
                {{ t(`${KEY}.filters.${option}`) }}
                <span v-if="filterCount(option) !== null" class="chip__count">{{
                  filterCount(option)
                }}</span>
              </button>
            </div>

            <label v-if="specializationOptions.length > 1" class="ibar__select">
              <span class="visually-hidden">{{ t(`${KEY}.filters.specialization`) }}</span>
              <i class="bi bi-bookmark-star" aria-hidden="true"></i>
              <select v-model="specialization" :aria-label="t(`${KEY}.filters.specialization`)">
                <option value="">{{ t(`${KEY}.filters.allSpecializations`) }}</option>
                <option v-for="option in specializationOptions" :key="option.id" :value="option.id">
                  {{ option.label }} ({{ option.count }})
                </option>
              </select>
              <i class="bi bi-chevron-down ibar__chev" aria-hidden="true"></i>
            </label>

            <label class="ibar__select">
              <span class="visually-hidden">{{ t(`${KEY}.filters.status`) }}</span>
              <i class="bi bi-toggle-on" aria-hidden="true"></i>
              <select v-model="status" :aria-label="t(`${KEY}.filters.status`)">
                <option v-for="option in STATUS_FILTERS" :key="option" :value="option">
                  {{ t(`${KEY}.filters.status_${option}`) }}
                </option>
              </select>
              <i class="bi bi-chevron-down ibar__chev" aria-hidden="true"></i>
            </label>

            <label class="ibar__select">
              <span class="visually-hidden">{{ t(`${KEY}.sort.label`) }}</span>
              <i class="bi bi-sort-down" aria-hidden="true"></i>
              <select v-model="sort" :aria-label="t(`${KEY}.sort.label`)">
                <option v-for="option in SORTS" :key="option" :value="option">
                  {{ t(`${KEY}.sort.${option}`) }}
                </option>
              </select>
              <i class="bi bi-chevron-down ibar__chev" aria-hidden="true"></i>
            </label>

            <label class="ibar__search">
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
                class="ibar__clear"
                :aria-label="t(`${KEY}.search.clear`)"
                @click="search = ''"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </label>
          </div>

          <!-- Directory -->
          <transition name="swap" mode="out-in">
            <div v-if="!initialized && loading" key="loading" class="idir" aria-busy="true">
              <div v-for="n in 6" :key="n" class="skel" :style="{ '--i': n }">
                <span class="skel__block skel__block--avatar"></span>
                <span class="skel__lines">
                  <span class="skel__block skel__block--title"></span>
                  <span class="skel__block skel__block--sub"></span>
                </span>
                <span class="skel__block skel__block--bar"></span>
              </div>
            </div>

            <section v-else-if="loadError && !views.length" key="error" class="iempty">
              <span class="iempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
              <h2 class="iempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
              <p class="iempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
              <AppActionButton icon="bi bi-arrow-clockwise" :loading="loading" @click="refresh">
                {{ t(`${KEY}.empty.retry`) }}
              </AppActionButton>
            </section>

            <div v-else-if="visible.length" key="list" class="idir">
              <header class="idir__head">
                <span class="idir__head-cell idir__head-cell--person">{{
                  t(`${KEY}.table.instructor`)
                }}</span>
                <span class="idir__head-cell">{{ t(`${KEY}.table.specialization`) }}</span>
                <span class="idir__head-cell">{{ t(`${KEY}.table.load`) }}</span>
                <span class="idir__head-cell">{{ t(`${KEY}.table.availability`) }}</span>
                <span class="idir__head-cell">{{ t(`${KEY}.table.status`) }}</span>
              </header>

              <ul class="idir__list">
                <InstructorRow
                  v-for="(view, index) in pageItems"
                  :key="view.id"
                  :can-delete="can.delete.value"
                  :index="index"
                  :view="view"
                  @delete="requestDelete(view)"
                  @open="editor.openInstructor(view)"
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

            <section v-else key="empty" class="iempty">
              <span class="iempty__icon" :class="{ 'iempty__icon--brand': !filtered }">
                <i
                  :class="filtered ? 'bi bi-search' : 'bi bi-person-video3'"
                  aria-hidden="true"
                ></i>
              </span>
              <h2 class="iempty__title">
                {{ filtered ? t(`${KEY}.empty.searchTitle`) : t(`${KEY}.empty.noneTitle`) }}
              </h2>
              <p class="iempty__text">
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
                {{ t(`${KEY}.actions.newInstructor`) }}
              </AppActionButton>
            </section>
          </transition>
        </div>
      </transition>
    </div>

    <InstructorEditor
      :can-create-specialization="can.createSpecialization.value"
      :editor="editor"
      :faculties="faculties"
      @create-specialization="openSpecializationDialog"
    />

    <!-- A specialization can be added without leaving the panel -->
    <SpecialityFormDialog
      :can-edit="can.createSpecialization.value"
      :draft="specializationDraft"
      :is-editing="false"
      :open="specializationDialogOpen"
      @cancel="specializationDialogOpen = false"
      @save="saveSpecialization"
      @update:code="specializationDraft.code = $event"
      @update:is-active="specializationDraft.is_active = $event"
      @update:name-ar="specializationDraft.name_ar = $event"
      @update:name-en="specializationDraft.name_en = $event"
    />

    <InstructorDeleteDialog
      :busy="deleting"
      :error="deleteError"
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
import { instructorErrorKey, teachingLoadFrom } from '@/features/instructors/lib/instructorErrors'
import { useInstructorEditor } from '@/features/instructors/model/composables/useInstructorEditor'
import { useInstructorsManagementPage } from '@/features/instructors/model/composables/useInstructorsManagementPage'
import { useInstructorsStore } from '@/features/instructors/model/stores/instructors.store'
import InstructorDeleteDialog from '@/features/instructors/ui/components/InstructorDeleteDialog.vue'
import InstructorEditor from '@/features/instructors/ui/components/InstructorEditor.vue'
import InstructorRow from '@/features/instructors/ui/components/InstructorRow.vue'
import { useSpecialitiesStore } from '@/features/specialities/model/stores/specialities.store'
import SpecialityFormDialog from '@/features/specialities/ui/components/SpecialityFormDialog.vue'

const KEY = 'pages.instructorsManagement'
const LOAD_FILTERS = ['all', 'over', 'under', 'free', 'noAvailability']
const STATUS_FILTERS = ['all', 'active', 'inactive']
const SORTS = ['name', 'load', 'free', 'sections', 'specialization']
const PAGE_SIZE = 25

const { t, locale } = useI18n()
const isRtl = computed(() => locale.value === 'ar')
const toast = useToast()
const store = useInstructorsStore()
const specialities = useSpecialitiesStore()

const {
  initialized,
  facultyId,
  canGroupByFaculty,
  groups,
  loading,
  loadError,
  refresh,
  specializations,
  faculties,
  views,
  visible,
  totals,
  search,
  status,
  load,
  specialization,
  specializationOptions,
  sort,
  filtered,
  clearFilters,
  can,
} = useInstructorsManagementPage()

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

const editor = useInstructorEditor({ specializations, faculties, canUpdate: can.update })

const statCells = computed(() => [
  {
    key: 'all',
    icon: 'bi bi-person-video3',
    label: t(`${KEY}.stats.instructors`),
    value: totals.value.all,
  },
  {
    key: 'hours',
    icon: 'bi bi-clock-history',
    label: t(`${KEY}.stats.plannedHours`),
    value: Math.round(totals.value.plannedHours),
    note: t(`${KEY}.stats.acrossSections`, { count: totals.value.sections }),
  },
  {
    key: 'over',
    icon: 'bi bi-exclamation-octagon',
    label: t(`${KEY}.stats.over`),
    value: totals.value.over,
    tone: totals.value.over ? 'danger' : '',
  },
  {
    key: 'grid',
    icon: 'bi bi-calendar2-x',
    label: t(`${KEY}.stats.withoutGrid`),
    value: totals.value.withoutAvailability,
  },
])

function filterCount(option) {
  const counts = {
    all: totals.value.all,
    over: totals.value.over,
    free: totals.value.free,
    noAvailability: totals.value.withoutAvailability,
  }
  return counts[option] ?? null
}

/* ---- One page of instructors at a time -------------------------------------------- */

const { page, pageSize, total, from, to, pageItems, setPage, setPageSize, reset } = usePagination(
  () => visible.value,
  { pageSize: PAGE_SIZE, storageKey: 'instructors' },
)

watch([search, status, load, specialization, sort], reset)

/* ---- Adding a specialization without leaving the panel ------------------------------ */

const specializationDialogOpen = ref(false)
const specializationDraft = ref(specialities.createEmptyDraft())

function openSpecializationDialog() {
  specializationDraft.value = specialities.createEmptyDraft()
  specializationDialogOpen.value = true
}

async function saveSpecialization() {
  if (!can.createSpecialization.value) return
  try {
    const created = await specialities.createSpecialityFromDraft(specializationDraft.value)
    if (!created) {
      toast.error(t(`${KEY}.errors.specializationIncomplete`))
      return
    }
    specializationDialogOpen.value = false
    // Select what was just added, so the panel carries on where it left off. The
    // saved row is used directly: codes keep the case they were typed in, so
    // looking one up by a lower-cased code found nothing.
    editor.useSpecialization(created.id)
    toast.success(t(`${KEY}.toasts.specializationCreated`))
  } catch (error) {
    toast.error(t(instructorErrorKey(error)))
  }
}

/* ---- Delete -------------------------------------------------------------------------- */

const pendingDelete = ref(null)
const deleting = ref(false)
const deleteError = ref('')
const deleteSessions = ref(0)

function requestDelete(view) {
  deleteError.value = ''
  deleteSessions.value = 0
  pendingDelete.value = view
}

async function confirmDelete() {
  const target = pendingDelete.value
  if (!target || deleting.value) return
  deleting.value = true
  deleteError.value = ''
  try {
    await store.removeInstructor(target.id)
    toast.success(t(`${KEY}.toasts.deleted`, { name: target.name }))
    pendingDelete.value = null
  } catch (error) {
    deleteError.value = t(instructorErrorKey(error, 'delete'))
    const teaching = teachingLoadFrom(error)
    if (teaching) deleteSessions.value = teaching.sessions
    // Sections may have been assigned meanwhile: reload and explain with the counts.
    if (error?.status === 422 && (await refresh())) {
      const fresh = views.value.find((view) => view.id === target.id)
      if (fresh) {
        pendingDelete.value = fresh
        if (fresh.sections > 0) deleteError.value = ''
      }
    }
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

.ip {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(12px, 1.4vw, 18px);
  max-width: 1240px;
  margin-inline: auto;
  padding-bottom: 72px;
}

/* ---- Hero ---------------------------------------------------------------------- */

.ih {
  position: relative;
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
  animation: rise 760ms var(--ot-ease-out) backwards;
}

@keyframes rise {
  from {
    opacity: 0;
    transform: translateY(-14px);
  }
}

.ih__cover {
  position: relative;
  height: 116px;
  overflow: hidden;
  background: linear-gradient(
    118deg,
    #064e3b 0%,
    #047857 26%,
    #0891b2 58%,
    var(--ot-brand-500) 84%,
    #7c3aed 100%
  );
}

.ih__cover::after {
  content: '';
  position: absolute;
  inset: 0;
  background: linear-gradient(
    100deg,
    transparent 30%,
    rgba(255, 255, 255, 0.22) 50%,
    transparent 70%
  );
  transform: translateX(-100%);
  animation: sheen 7.5s var(--ot-ease) 1.4s infinite;
}

@keyframes sheen {
  0% {
    transform: translateX(-100%);
  }
  30%,
  100% {
    transform: translateX(100%);
  }
}

.ih__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(42px);
  mix-blend-mode: screen;
  opacity: 0.7;
}

.ih__orb--a {
  width: 300px;
  height: 300px;
  top: -170px;
  inset-inline-start: 10%;
  background: radial-gradient(circle, #6ee7b7 0%, transparent 66%);
  animation: orb-a 16s var(--ot-ease) infinite alternate;
}

.ih__orb--b {
  width: 320px;
  height: 320px;
  top: -180px;
  inset-inline-end: 8%;
  background: radial-gradient(circle, #a5b4fc 0%, transparent 66%);
  animation: orb-b 19s var(--ot-ease) infinite alternate;
}

.ih__orb--c {
  width: 230px;
  height: 230px;
  bottom: -150px;
  inset-inline-start: 46%;
  background: radial-gradient(circle, #67e8f9 0%, transparent 66%);
  animation: orb-c 13s var(--ot-ease) infinite alternate;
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
    transform: translate3d(-100px, -50px, 0) scale(1.3);
  }
}

/* A week of slots, drifting behind the title. */
.ih__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgba(255, 255, 255, 0.12) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255, 255, 255, 0.14) 1px, transparent 1px);
  background-size: 46px 20px;
  -webkit-mask-image: radial-gradient(120% 90% at 50% 0%, rgba(0, 0, 0, 0.85), transparent 75%);
  mask-image: radial-gradient(120% 90% at 50% 0%, rgba(0, 0, 0, 0.85), transparent 75%);
  animation: mesh 32s linear infinite;
}

@keyframes mesh {
  to {
    background-position:
      0 200px,
      460px 0;
  }
}

.ih__body {
  position: relative;
  display: flex;
  align-items: flex-end;
  gap: 22px;
  padding: 0 28px 20px;
}

/* ---- The 3D stack ---------------------------------------------------------------- */

.ih__stack {
  position: relative;
  flex-shrink: 0;
  width: 112px;
  height: 112px;
  margin-top: -58px;
  perspective: 780px;
  animation: stack-in 1s var(--ot-ease-spring) 180ms backwards;
}

@keyframes stack-in {
  from {
    opacity: 0;
    transform: translateY(20px) scale(0.72);
  }
}

.ih__stack-inner {
  position: absolute;
  inset: 0;
  transform-style: preserve-3d;
  transform: rotateX(54deg) rotateZ(-42deg);
  animation: stack-float 6.5s var(--ot-ease) infinite alternate;
}

@keyframes stack-float {
  to {
    transform: rotateX(54deg) rotateZ(-42deg) translateZ(10px);
  }
}

.ih__plate {
  position: absolute;
  inset: 16px;
  border-radius: 18px;
  transform-style: preserve-3d;
  animation: spread 6.5s var(--ot-ease) infinite alternate;
}

.ih__plate--3 {
  --z: 0px;
  --z-open: 0px;
  background: linear-gradient(140deg, #67e8f9, #0891b2);
  box-shadow: 0 26px 36px -12px rgba(8, 145, 178, 0.45);
}

.ih__plate--2 {
  --z: 14px;
  --z-open: 26px;
  background: linear-gradient(140deg, #a7f3d0, #10b981);
}

.ih__plate--1 {
  --z: 28px;
  --z-open: 52px;
  display: grid;
  place-items: center;
  background:
    radial-gradient(120% 90% at 20% 0%, rgba(255, 255, 255, 0.45), transparent 55%),
    linear-gradient(140deg, #34d399, #047857);
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.4);
}

.ih__plate {
  transform: translateZ(var(--z));
}

@keyframes spread {
  to {
    transform: translateZ(var(--z-open));
  }
}

.ih__face {
  display: block;
  font-size: 30px;
  color: #fff;
  transform: rotateZ(42deg) rotateX(-54deg) translateY(-12px);
  filter: drop-shadow(0 6px 8px rgba(4, 60, 40, 0.5));
}

/* ---- Hero text and stats ------------------------------------------------------------ */

.ih__text {
  flex: 1;
  min-width: 0;
  padding-top: 14px;
  animation: text-in 700ms var(--ot-ease-out) 320ms backwards;
}

@keyframes text-in {
  from {
    opacity: 0;
    transform: translateY(10px);
  }
}

.ih__title {
  margin: 0;
  font-size: clamp(1.3rem, 2.1vw, 1.7rem);
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--ot-text);
}

.ih__subtitle {
  margin: 4px 0 0;
  max-width: 600px;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.ih__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  flex-shrink: 0;
  animation: text-in 700ms var(--ot-ease-out) 420ms backwards;
}

.ih__stats {
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  margin: 0;
  border-top: 1px solid var(--ot-border-soft);
}

.stat {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 4px;
  padding: 16px 28px;
  border-inline-start: 1px solid var(--ot-border-soft);
  animation: text-in 640ms var(--ot-ease-out) backwards;
  animation-delay: calc(480ms + var(--s) * 70ms);
}

.stat:first-child {
  border-inline-start: none;
}

.stat__label {
  display: flex;
  align-items: center;
  gap: 7px;
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.stat__label i {
  font-size: 12px;
  letter-spacing: 0;
}

.stat__value {
  display: flex;
  align-items: baseline;
  gap: 7px;
  margin: 0;
  font-size: 1.5rem;
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.stat__value small {
  font-size: 0.66rem;
  font-weight: 700;
  letter-spacing: 0;
  color: var(--ot-text-faint);
}

.stat__value--brand {
  background: linear-gradient(120deg, #059669, var(--ot-cyan));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}

.stat__value--danger {
  color: #be123c;
}

/* ---- The alarm ---------------------------------------------------------------------- */

.alarm {
  display: flex;
  align-items: center;
  gap: 14px;
  width: 100%;
  padding: 14px 18px;
  border-radius: var(--ot-r-md);
  border: 1px solid color-mix(in srgb, var(--ot-danger) 45%, transparent);
  background: color-mix(in srgb, var(--ot-danger) 8%, var(--ot-surface));
  font: inherit;
  text-align: start;
  color: #9f1239;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
  animation: text-in 600ms var(--ot-ease-out) 200ms backwards;
}

.alarm:hover {
  background: color-mix(in srgb, var(--ot-danger) 13%, var(--ot-surface));
  transform: translateY(-1px);
}

.alarm:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring-danger);
}

.alarm > i {
  font-size: 20px;
}

.alarm__text {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 2px;
  flex: 1;
  min-width: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
}

.alarm__cta {
  flex-shrink: 0;
  padding: 6px 12px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font-size: var(--ot-t-xs);
  font-weight: 800;
}

/* ---- Filter bar (sticky) --------------------------------------------------------------- */

.ibar {
  position: sticky;
  top: 0;
  z-index: 6;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 10px;
  padding-block: 8px;
  background: color-mix(in srgb, var(--ot-bg) 86%, transparent);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
  animation: text-in 640ms var(--ot-ease-out) 380ms backwards;
}

.ibar__chips {
  display: flex;
  gap: 4px;
  padding: 4px;
  border-radius: 14px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xs);
  overflow-x: auto;
  scrollbar-width: none;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  height: 36px;
  padding: 0 14px;
  border: none;
  border-radius: 10px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
  white-space: nowrap;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.chip:hover:not(.is-on) {
  background: var(--ot-surface-3);
  color: var(--ot-text);
}

.chip.is-on {
  background: color-mix(in srgb, var(--ot-emerald) 15%, transparent);
  color: #047857;
}

.chip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.chip__count {
  display: grid;
  place-items: center;
  min-width: 20px;
  height: 18px;
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: 0.62rem;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
}

.chip.is-on .chip__count {
  background: rgba(255, 255, 255, 0.6);
}

.ibar__select {
  position: relative;
  display: flex;
  align-items: center;
  height: 44px;
  border-radius: 14px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xs);
}

.ibar__select:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.ibar__select > i:first-of-type {
  position: absolute;
  inset-inline-start: 13px;
  font-size: 13px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.ibar__select select {
  height: 100%;
  padding-inline: 36px 32px;
  border: none;
  border-radius: inherit;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
  outline: none;
}

.ibar__chev {
  position: absolute;
  inset-inline-end: 12px;
  font-size: 10px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.ibar__search {
  display: flex;
  align-items: center;
  flex: 1 1 200px;
  max-width: 360px;
  height: 44px;
  margin-inline-start: auto;
  border-radius: 14px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xs);
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.ibar__search:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.ibar__search > i {
  width: 40px;
  text-align: center;
  color: var(--ot-text-faint);
}

.ibar__search input {
  flex: 1;
  min-width: 0;
  height: 100%;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  outline: none;
}

.ibar__search input::-webkit-search-cancel-button {
  display: none;
}

.ibar__clear {
  display: grid;
  place-items: center;
  width: 36px;
  height: 100%;
  border: none;
  background: transparent;
  color: var(--ot-text-faint);
  cursor: pointer;
}

.ibar__clear:hover {
  color: var(--ot-text);
}

/* ---- Directory ------------------------------------------------------------------------- */

.idir {
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
  animation: text-in 560ms var(--ot-ease-out) backwards;
}

.idir__head {
  display: grid;
  grid-template-columns:
    44px minmax(170px, 1.7fr) minmax(130px, 1.1fr) minmax(150px, 1.3fr) minmax(110px, 0.9fr)
    minmax(90px, 0.7fr) auto;
  gap: 14px;
  padding: 12px 22px;
  background: var(--ot-surface-2);
  border-bottom: 1px solid var(--ot-border-soft);
}

.idir__head-cell {
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.idir__head-cell--person {
  grid-column: 1 / 3;
}

.idir__list {
  margin: 0;
  padding: 0;
  list-style: none;
}

@media (max-width: 1180px) {
  .idir__head {
    display: none;
  }
}

/* ---- Empty, error and skeleton ------------------------------------------------------------ */

.iempty {
  display: grid;
  justify-items: center;
  gap: 10px;
  padding: 56px 24px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  text-align: center;
}

.iempty__icon {
  display: grid;
  place-items: center;
  width: 62px;
  height: 62px;
  margin-bottom: 4px;
  border-radius: 20px;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 25px;
}

.iempty__icon--brand {
  background: linear-gradient(140deg, #34d399, #047857);
  color: #fff;
  box-shadow: 0 14px 30px -14px rgba(4, 120, 87, 0.6);
}

.iempty__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.iempty__text {
  max-width: 400px;
  margin: 0 0 6px;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.skel {
  display: flex;
  align-items: center;
  gap: 14px;
  padding: 14px 22px;
  border-top: 1px solid var(--ot-border-soft);
  animation: text-in 500ms var(--ot-ease-out) backwards calc(var(--i) * 60ms);
}

.skel:first-child {
  border-top: none;
}

.skel__lines {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 8px;
  flex: 1;
}

.skel__block {
  display: block;
  border-radius: var(--ot-r-pill);
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 0%,
    var(--ot-border) 50%,
    var(--ot-surface-3) 100%
  );
  background-size: 200% 100%;
  animation: shimmer 1.3s linear infinite;
}

.skel__block--avatar {
  width: 44px;
  height: 44px;
  border-radius: 15px;
}

.skel__block--title {
  width: 38%;
  height: 11px;
}

.skel__block--sub {
  width: 24%;
  height: 9px;
}

.skel__block--bar {
  width: 150px;
  height: 10px;
}

@keyframes shimmer {
  to {
    background-position: -200% 0;
  }
}

/* ---- Swap ------------------------------------------------------------------------------- */

.swap-enter-active,
.swap-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.swap-enter-from {
  opacity: 0;
  transform: translateY(10px);
}

.swap-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

/* ---- Responsive --------------------------------------------------------------------------- */

@media (max-width: 900px) {
  .ih__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }

  .stat:nth-child(3) {
    border-inline-start: none;
  }

  .stat:nth-child(n + 3) {
    border-top: 1px solid var(--ot-border-soft);
  }
}

@media (max-width: 720px) {
  .ih__cover {
    height: 100px;
  }

  .ih__body {
    flex-direction: column;
    align-items: center;
    gap: 10px;
    padding: 0 18px 18px;
    text-align: center;
  }

  .ih__text {
    padding-top: 0;
  }

  .ih__subtitle {
    margin-inline: auto;
  }

  .ih__actions {
    justify-content: center;
  }

  .stat {
    padding: 14px 18px;
  }

  .ibar__chips {
    flex: 1 1 100%;
  }

  .ibar__search {
    max-width: none;
    margin-inline-start: 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .ih__stack-inner,
  .ih__plate,
  .ih__mesh,
  .ih__cover::after,
  .ih__orb {
    animation: none;
  }
}
</style>
