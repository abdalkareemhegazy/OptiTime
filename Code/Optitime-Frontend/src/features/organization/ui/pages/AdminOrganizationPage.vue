<template>
  <AppShell :page-title="t('routes.organizationManagement')">
    <div class="op">
      <!-- Hero -->
      <header class="oh">
        <div class="oh__cover" aria-hidden="true">
          <span class="oh__orb oh__orb--a"></span>
          <span class="oh__orb oh__orb--b"></span>
          <span class="oh__orb oh__orb--c"></span>
          <span class="oh__mesh"></span>
        </div>

        <div class="oh__body">
          <!-- The structure itself, drawn in 3D -->
          <div class="oh__chart" aria-hidden="true">
            <div class="oh__chart-inner">
              <span class="oh__link oh__link--stem"></span>
              <span class="oh__link oh__link--bar"></span>
              <span class="oh__link oh__link--drop-a"></span>
              <span class="oh__link oh__link--drop-b"></span>
              <span class="oh__node oh__node--root"></span>
              <span class="oh__node oh__node--a"></span>
              <span class="oh__node oh__node--b"></span>
            </div>
          </div>

          <div class="oh__text">
            <h1 class="oh__title">{{ t(`${KEY}.title`) }}</h1>
            <p class="oh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
          </div>

          <div class="oh__actions">
            <AppActionButton
              v-if="can.createFaculty.value"
              icon="bi bi-plus-lg"
              variant="primary"
              @click="editor.openCreateFaculty()"
            >
              {{ t(`${KEY}.actions.newFaculty`) }}
            </AppActionButton>
          </div>
        </div>

        <dl class="oh__stats">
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
            <dd class="stat__value" :class="{ 'stat__value--brand': index === 0 }">
              <AppCountUp :delay="index * 80" :value="stat.value" />
              <small v-if="stat.note">{{ stat.note }}</small>
            </dd>
          </div>
        </dl>
      </header>

      <!-- Departments whose faculty is gone: rare, but they must not disappear -->
      <div v-if="orphans.length" class="orphans" role="alert">
        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
        <div class="orphans__text">
          <strong>{{ t(`${KEY}.orphans.title`, { count: orphans.length }) }}</strong>
          <span>{{ t(`${KEY}.orphans.text`) }}</span>
        </div>
        <div class="orphans__list">
          <button
            v-for="orphan in orphans"
            :key="orphan.id"
            type="button"
            class="orphans__chip"
            @click="editor.openDepartment(orphan.entity)"
          >
            {{ orphan.name }}
          </button>
        </div>
      </div>

      <!-- View, filters and search -->
      <div class="obar">
        <div ref="tabsEl" class="obar__tabs" role="tablist" :aria-label="t(`${KEY}.views.label`)">
          <span
            class="obar__ink"
            :class="{ 'is-ready': ink.ready }"
            :style="{ '--x': `${ink.x}px`, '--w': `${ink.w}px` }"
            aria-hidden="true"
          ></span>
          <button
            v-for="option in VIEW_MODES"
            :key="option.key"
            type="button"
            role="tab"
            class="obar__tab"
            :class="{ 'is-active': mode === option.key }"
            :data-view="option.key"
            :aria-selected="mode === option.key ? 'true' : 'false'"
            @click="mode = option.key"
          >
            <i :class="option.icon" aria-hidden="true"></i>
            {{ t(`${KEY}.views.${option.key}`) }}
          </button>
        </div>

        <div class="obar__filters" role="group" :aria-label="t(`${KEY}.filters.label`)">
          <button
            v-for="option in STATUS_FILTERS"
            :key="option"
            type="button"
            class="chip"
            :class="{ 'is-on': status === option }"
            :aria-pressed="status === option ? 'true' : 'false'"
            @click="status = option"
          >
            {{ t(`${KEY}.filters.${option}`) }}
          </button>
        </div>

        <label class="obar__sort">
          <span class="visually-hidden">{{ t(`${KEY}.sort.label`) }}</span>
          <i class="bi bi-sort-down" aria-hidden="true"></i>
          <select v-model="sort" :aria-label="t(`${KEY}.sort.label`)">
            <option v-for="option in SORTS" :key="option" :value="option">
              {{ t(`${KEY}.sort.${option}`) }}
            </option>
          </select>
          <i class="bi bi-chevron-down obar__sort-chev" aria-hidden="true"></i>
        </label>

        <label class="obar__search">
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
            class="obar__clear"
            :aria-label="t(`${KEY}.search.clear`)"
            @click="search = ''"
          >
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </label>
      </div>

      <!-- Content -->
      <transition name="swap" mode="out-in">
        <div v-if="!initialized && loading" key="loading" class="ogrid" aria-busy="true">
          <div v-for="n in 4" :key="n" class="skel" :style="{ '--i': n }">
            <div class="skel__head">
              <span class="skel__block skel__block--emblem"></span>
              <span class="skel__lines">
                <span class="skel__block skel__block--title"></span>
                <span class="skel__block skel__block--sub"></span>
              </span>
            </div>
            <span class="skel__block skel__block--row"></span>
            <span class="skel__block skel__block--row"></span>
            <span class="skel__block skel__block--row skel__block--short"></span>
          </div>
        </div>

        <section v-else-if="loadError && !faculties.length" key="error" class="oempty">
          <span class="oempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
          <h2 class="oempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
          <p class="oempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
          <AppActionButton icon="bi bi-arrow-clockwise" :loading="loading" @click="refresh">
            {{ t(`${KEY}.empty.retry`) }}
          </AppActionButton>
        </section>

        <section v-else-if="!faculties.length" key="first" class="oempty">
          <span class="oempty__icon oempty__icon--brand"
            ><i class="bi bi-bank" aria-hidden="true"></i
          ></span>
          <h2 class="oempty__title">{{ t(`${KEY}.empty.firstTitle`) }}</h2>
          <p class="oempty__text">{{ t(`${KEY}.empty.firstText`) }}</p>
          <AppActionButton
            v-if="can.createFaculty.value"
            icon="bi bi-plus-lg"
            variant="primary"
            @click="editor.openCreateFaculty()"
          >
            {{ t(`${KEY}.actions.newFaculty`) }}
          </AppActionButton>
        </section>

        <div v-else-if="mode === 'cards'" key="cards">
          <TransitionGroup v-if="views.length" class="ogrid" name="card" tag="div">
            <FacultyCard
              v-for="(view, index) in views"
              :key="view.id"
              :can-create-department="can.createDepartment.value"
              :can-delete="can.deleteFaculty.value"
              :can-delete-department="can.deleteDepartment.value"
              :index="index"
              :view="view"
              @add-department="editor.openCreateDepartment(view.id)"
              @delete="requestDelete(view)"
              @delete-department="requestDelete($event)"
              @open="editor.openFaculty(view.entity)"
              @open-department="editor.openDepartment($event.entity)"
              @show-tree="showInTree(view)"
            />
            <button
              v-if="can.createFaculty.value && !filtered"
              key="create-tile"
              type="button"
              class="ocreate"
              :style="{ '--i': Math.min(views.length, 10) }"
              @click="editor.openCreateFaculty()"
            >
              <span class="ocreate__plus"><i class="bi bi-plus-lg" aria-hidden="true"></i></span>
              <span class="ocreate__title">{{ t(`${KEY}.create.title`) }}</span>
              <span class="ocreate__text">{{ t(`${KEY}.create.text`) }}</span>
            </button>
          </TransitionGroup>

          <section v-else class="oempty">
            <span class="oempty__icon"><i class="bi bi-search" aria-hidden="true"></i></span>
            <h2 class="oempty__title">{{ t(`${KEY}.empty.searchTitle`) }}</h2>
            <p class="oempty__text">{{ t(`${KEY}.empty.searchText`) }}</p>
            <AppActionButton icon="bi bi-x-lg" @click="clearFilters">
              {{ t(`${KEY}.empty.clearFilters`) }}
            </AppActionButton>
          </section>
        </div>

        <OrgTree
          v-else
          key="tree"
          :can-create-department="can.createDepartment.value"
          :focus-id="treeFocusId"
          :totals="totals"
          :views="views"
          @add-department="editor.openCreateDepartment($event.id)"
          @open-department="editor.openDepartment($event.entity)"
          @open-faculty="editor.openFaculty($event.entity)"
        />
      </transition>
    </div>

    <OrgEditor :editor="editor" :faculties="faculties" />

    <OrgDeleteDialog
      :busy="deleting"
      :error="deleteError"
      :target="pendingDelete"
      @cancel="pendingDelete = null"
      @confirm="confirmDelete"
    />
  </AppShell>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useToast } from 'vue-toastification'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppShell from '@/components/layout/AppShell.vue'
import { organizationErrorKey } from '@/features/organization/lib/orgErrors'
import { useOrgEditor } from '@/features/organization/model/composables/useOrgEditor'
import { useOrganizationPage } from '@/features/organization/model/composables/useOrganizationPage'
import { useOrganizationStore } from '@/features/organization/model/stores/organization.store'
import FacultyCard from '@/features/organization/ui/components/FacultyCard.vue'
import OrgDeleteDialog from '@/features/organization/ui/components/OrgDeleteDialog.vue'
import OrgEditor from '@/features/organization/ui/components/OrgEditor.vue'
import OrgTree from '@/features/organization/ui/components/OrgTree.vue'

const KEY = 'pages.organization'
const VIEW_STORAGE_KEY = 'optitime.organization.view'
const VIEW_MODES = [
  { key: 'cards', icon: 'bi bi-grid-3x2-gap' },
  { key: 'tree', icon: 'bi bi-diagram-3' },
]
const STATUS_FILTERS = ['all', 'active', 'inactive']
const SORTS = ['code', 'departments', 'courses', 'members']

const { t } = useI18n()
const toast = useToast()
const store = useOrganizationStore()

const {
  initialized,
  loading,
  loadError,
  refresh,
  faculties,
  views,
  orphans,
  totals,
  search,
  status,
  sort,
  filtered,
  can,
} = useOrganizationPage()

const editor = useOrgEditor({
  faculties,
  canUpdateFaculty: can.updateFaculty,
  canUpdateDepartment: can.updateDepartment,
})

const statCells = computed(() => [
  {
    key: 'faculties',
    icon: 'bi bi-bank',
    label: t(`${KEY}.metrics.faculties`),
    value: totals.value.faculties,
    note:
      totals.value.activeFaculties !== totals.value.faculties
        ? t(`${KEY}.metrics.activeOf`, { count: totals.value.activeFaculties })
        : '',
  },
  {
    key: 'departments',
    icon: 'bi bi-diagram-3',
    label: t(`${KEY}.metrics.departments`),
    value: totals.value.departments,
    note:
      totals.value.activeDepartments !== totals.value.departments
        ? t(`${KEY}.metrics.activeOf`, { count: totals.value.activeDepartments })
        : '',
  },
  {
    key: 'courses',
    icon: 'bi bi-journal-bookmark',
    label: t(`${KEY}.metrics.courses`),
    value: totals.value.courses,
  },
  {
    key: 'members',
    icon: 'bi bi-people',
    label: t(`${KEY}.metrics.members`),
    value: totals.value.members,
  },
])

function clearFilters() {
  search.value = ''
  status.value = 'all'
}

/* ---- View mode (remembered per browser) -------------------------------------- */

function readStoredMode() {
  try {
    return window.localStorage.getItem(VIEW_STORAGE_KEY) === 'tree' ? 'tree' : 'cards'
  } catch {
    return 'cards'
  }
}

const mode = ref(readStoredMode())
const treeFocusId = ref('')

watch(mode, (value) => {
  try {
    window.localStorage.setItem(VIEW_STORAGE_KEY, value)
  } catch {
    // Storage can be unavailable; the choice then lasts for this visit only.
  }
})

/** "Show all" on a card opens the chart with that faculty expanded. */
function showInTree(view) {
  treeFocusId.value = view.id
  mode.value = 'tree'
}

// The ink slides under the active tab; tabs differ in width, so it is measured.
const tabsEl = ref(null)
const ink = reactive({ x: 0, w: 0, ready: false })
let tabsResize = null

function measureInk() {
  const tab = tabsEl.value?.querySelector(`[data-view="${mode.value}"]`)
  if (!tab) return
  ink.x = tab.offsetLeft
  ink.w = tab.offsetWidth
  ink.ready = true
}

watch([mode, () => t(`${KEY}.views.cards`)], () => nextTick(measureInk))

onMounted(() => {
  nextTick(measureInk)
  if (typeof ResizeObserver !== 'undefined' && tabsEl.value) {
    tabsResize = new ResizeObserver(measureInk)
    tabsResize.observe(tabsEl.value)
  }
})

onBeforeUnmount(() => tabsResize?.disconnect())

/* ---- Delete ------------------------------------------------------------------- */

const pendingDelete = ref(null)
const deleting = ref(false)
const deleteError = ref('')

function requestDelete(view) {
  deleteError.value = ''
  pendingDelete.value = view
}

async function confirmDelete() {
  const target = pendingDelete.value
  if (!target || deleting.value) return
  deleting.value = true
  deleteError.value = ''
  try {
    if (target.kind === 'faculty') await store.removeFaculty(target.id)
    else await store.removeDepartment(target.id)
    toast.success(t(`${KEY}.toasts.deleted`, { name: target.name }))
    pendingDelete.value = null
  } catch (error) {
    deleteError.value = t(organizationErrorKey(error, 'delete'))
    // Something may have been added to it meanwhile: reload, and let the
    // dialog explain with the current counts.
    if (error?.status === 422 && (await refresh())) {
      const fresh = findView(target)
      if (fresh) {
        pendingDelete.value = fresh
        if (fresh.courses > 0 || fresh.members > 0) deleteError.value = ''
      }
    }
  } finally {
    deleting.value = false
  }
}

function findView(target) {
  if (target.kind === 'faculty') return views.value.find((view) => view.id === target.id)
  return views.value
    .flatMap((view) => view.departments)
    .find((department) => department.id === target.id)
}
</script>

<style scoped>
.op {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(14px, 1.6vw, 20px);
  max-width: 1220px;
  margin-inline: auto;
  padding-bottom: 72px;
}

/* ---- Hero -------------------------------------------------------------------- */

.oh {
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

.oh__cover {
  position: relative;
  height: 116px;
  overflow: hidden;
  background: linear-gradient(
    118deg,
    #14225e 0%,
    #1d4ed8 28%,
    var(--ot-brand-500) 58%,
    #7c3aed 80%,
    #0891b2 100%
  );
}

.oh__cover::after {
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

.oh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(42px);
  mix-blend-mode: screen;
  opacity: 0.72;
}

.oh__orb--a {
  width: 300px;
  height: 300px;
  top: -170px;
  inset-inline-start: 10%;
  background: radial-gradient(circle, #67e8f9 0%, transparent 66%);
  animation: orb-a 16s var(--ot-ease) infinite alternate;
}

.oh__orb--b {
  width: 320px;
  height: 320px;
  top: -180px;
  inset-inline-end: 8%;
  background: radial-gradient(circle, #a5b4fc 0%, transparent 66%);
  animation: orb-b 19s var(--ot-ease) infinite alternate;
}

.oh__orb--c {
  width: 230px;
  height: 230px;
  bottom: -150px;
  inset-inline-start: 48%;
  background: radial-gradient(circle, #f0abfc 0%, transparent 66%);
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

.oh__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgba(255, 255, 255, 0.12) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255, 255, 255, 0.12) 1px, transparent 1px);
  background-size: 24px 24px;
  -webkit-mask-image: radial-gradient(120% 90% at 50% 0%, rgba(0, 0, 0, 0.9), transparent 75%);
  mask-image: radial-gradient(120% 90% at 50% 0%, rgba(0, 0, 0, 0.9), transparent 75%);
  animation: mesh 36s linear infinite;
}

@keyframes mesh {
  to {
    background-position:
      0 240px,
      240px 0;
  }
}

.oh__body {
  position: relative;
  display: flex;
  align-items: flex-end;
  gap: 22px;
  padding: 0 28px 20px;
}

/* ---- The 3D chart in the hero -------------------------------------------------- */

.oh__chart {
  position: relative;
  flex-shrink: 0;
  width: 112px;
  height: 112px;
  margin-top: -58px;
  perspective: 760px;
  animation: chart-in 1s var(--ot-ease-spring) 180ms backwards;
}

@keyframes chart-in {
  from {
    opacity: 0;
    transform: translateY(20px) scale(0.72);
  }
}

.oh__chart-inner {
  position: absolute;
  inset: 0;
  transform-style: preserve-3d;
  transform: rotateX(56deg) rotateZ(-45deg);
  animation: chart-float 6.5s var(--ot-ease) infinite alternate;
}

@keyframes chart-float {
  to {
    transform: rotateX(56deg) rotateZ(-45deg) translateZ(10px);
  }
}

.oh__node,
.oh__link {
  position: absolute;
  border-radius: 8px;
}

.oh__node {
  box-shadow: 0 14px 20px -10px rgba(16, 12, 70, 0.55);
}

.oh__node--root {
  top: 6px;
  inset-inline-start: 32px;
  width: 46px;
  height: 30px;
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  transform: translateZ(26px);
}

.oh__node--a {
  top: 74px;
  inset-inline-start: 2px;
  width: 36px;
  height: 24px;
  background: linear-gradient(140deg, #67e8f9, #0891b2);
  transform: translateZ(10px);
}

.oh__node--b {
  top: 74px;
  inset-inline-start: 66px;
  width: 36px;
  height: 24px;
  background: linear-gradient(140deg, #c4b5fd, #7c3aed);
  transform: translateZ(10px);
}

.oh__link {
  background: rgba(255, 255, 255, 0.75);
  box-shadow: 0 2px 6px rgba(16, 12, 70, 0.25);
}

.oh__link--stem {
  top: 36px;
  inset-inline-start: 53px;
  width: 4px;
  height: 22px;
  transform: translateZ(14px);
}

.oh__link--bar {
  top: 56px;
  inset-inline-start: 18px;
  width: 72px;
  height: 4px;
  transform: translateZ(14px);
}

.oh__link--drop-a {
  top: 56px;
  inset-inline-start: 18px;
  width: 4px;
  height: 20px;
  transform: translateZ(12px);
}

.oh__link--drop-b {
  top: 56px;
  inset-inline-start: 86px;
  width: 4px;
  height: 20px;
  transform: translateZ(12px);
}

/* ---- Hero text and stats ---------------------------------------------------------- */

.oh__text {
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

.oh__title {
  margin: 0;
  font-size: clamp(1.3rem, 2.1vw, 1.7rem);
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--ot-text);
}

.oh__subtitle {
  margin: 4px 0 0;
  max-width: 580px;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.oh__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  flex-shrink: 0;
  animation: text-in 700ms var(--ot-ease-out) 420ms backwards;
}

.oh__stats {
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
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}

.stat__value--brand small {
  color: var(--ot-text-faint);
  -webkit-text-fill-color: var(--ot-text-faint);
}

/* ---- Orphans ------------------------------------------------------------------------ */

.orphans {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px 16px;
  padding: 14px 18px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-amber) 12%, var(--ot-surface));
  border: 1px solid color-mix(in srgb, var(--ot-amber) 45%, transparent);
  color: #92400e;
}

.orphans > i {
  font-size: 18px;
}

.orphans__text {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 2px;
  flex: 1;
  min-width: 180px;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
}

.orphans__list {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.orphans__chip {
  height: 28px;
  padding: 0 12px;
  border: 1px solid color-mix(in srgb, var(--ot-amber) 55%, transparent);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #92400e;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.orphans__chip:hover {
  background: color-mix(in srgb, var(--ot-amber) 16%, var(--ot-surface));
}

/* ---- Toolbar (sticky) ----------------------------------------------------------------- */

.obar {
  position: sticky;
  top: 0;
  z-index: 6;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  padding-block: 8px;
  background: color-mix(in srgb, var(--ot-bg) 86%, transparent);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
  animation: text-in 640ms var(--ot-ease-out) 380ms backwards;
}

.obar__tabs {
  position: relative;
  display: flex;
  gap: 2px;
  padding: 4px;
  border-radius: 14px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xs);
}

/* Physical left + translateX follow offsetLeft, which is the same in both directions. */
.obar__ink {
  position: absolute;
  top: 4px;
  bottom: 4px;
  left: 0;
  width: var(--w);
  border-radius: 10px;
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-brand-700));
  box-shadow: var(--ot-shadow-glow-soft);
  transform: translateX(var(--x));
  opacity: 0;
  transition:
    transform var(--ot-d-slow) var(--ot-ease-spring),
    width var(--ot-d-slow) var(--ot-ease-spring),
    opacity var(--ot-d-base) var(--ot-ease);
}

.obar__ink.is-ready {
  opacity: 1;
}

.obar__tab {
  position: relative;
  z-index: 1;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  height: 36px;
  padding: 0 16px;
  border: none;
  border-radius: 10px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text-muted);
  white-space: nowrap;
  cursor: pointer;
  transition: color var(--ot-d-base) var(--ot-ease);
}

.obar__tab:hover:not(.is-active) {
  color: var(--ot-text);
}

.obar__tab.is-active {
  color: #fff;
}

.obar__tab:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.obar__filters {
  display: flex;
  gap: 4px;
  padding: 4px;
  border-radius: 14px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xs);
}

.chip {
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
  background: color-mix(in srgb, var(--ot-brand-500) 12%, transparent);
  color: var(--ot-brand-700);
}

.chip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.obar__sort {
  position: relative;
  display: flex;
  align-items: center;
  height: 46px;
  border-radius: 14px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xs);
}

.obar__sort:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.obar__sort > i:first-of-type {
  position: absolute;
  inset-inline-start: 14px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.obar__sort select {
  height: 100%;
  padding-inline: 40px 34px;
  border: none;
  border-radius: inherit;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
  outline: none;
}

.obar__sort-chev {
  position: absolute;
  inset-inline-end: 13px;
  font-size: 11px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.obar__search {
  display: flex;
  align-items: center;
  flex: 1 1 220px;
  max-width: 380px;
  height: 46px;
  margin-inline-start: auto;
  border-radius: 14px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xs);
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.obar__search:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.obar__search > i {
  width: 42px;
  text-align: center;
  color: var(--ot-text-faint);
}

.obar__search input {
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

.obar__search input::-webkit-search-cancel-button {
  display: none;
}

.obar__clear {
  display: grid;
  place-items: center;
  width: 38px;
  height: 100%;
  border: none;
  background: transparent;
  color: var(--ot-text-faint);
  cursor: pointer;
}

.obar__clear:hover {
  color: var(--ot-text);
}

/* ---- Card grid ------------------------------------------------------------------------- */

.ogrid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 360px), 1fr));
  gap: 18px;
}

.card-move,
.card-enter-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-slow) var(--ot-ease-out);
}

.card-leave-active {
  transition: opacity 180ms var(--ot-ease);
}

.card-enter-from,
.card-leave-to {
  opacity: 0;
  transform: scale(0.96);
}

.ocreate {
  display: grid;
  place-content: center;
  justify-items: center;
  gap: 8px;
  min-height: 340px;
  padding: 24px;
  border-radius: var(--ot-r-lg);
  border: 2px dashed var(--ot-border-strong);
  background:
    radial-gradient(
      80% 60% at 50% 30%,
      color-mix(in srgb, var(--ot-brand-500) 7%, transparent),
      transparent 70%
    ),
    color-mix(in srgb, var(--ot-surface) 55%, transparent);
  font: inherit;
  text-align: center;
  cursor: pointer;
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    background var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
  animation: text-in 640ms var(--ot-ease-out) backwards;
  animation-delay: calc(120ms + var(--i) * 70ms);
}

.ocreate:hover {
  border-color: var(--ot-brand-400);
  background:
    radial-gradient(
      80% 60% at 50% 30%,
      color-mix(in srgb, var(--ot-brand-500) 12%, transparent),
      transparent 70%
    ),
    var(--ot-surface);
  transform: translateY(-2px);
}

.ocreate:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.ocreate__plus {
  display: grid;
  place-items: center;
  width: 58px;
  height: 58px;
  margin-bottom: 6px;
  border-radius: 20px;
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  color: #fff;
  font-size: 24px;
  box-shadow: var(--ot-shadow-glow-soft);
  transition: transform var(--ot-d-slow) var(--ot-ease-spring);
}

.ocreate:hover .ocreate__plus {
  transform: rotate(90deg) scale(1.06);
}

.ocreate__title {
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.ocreate__text {
  max-width: 250px;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

/* ---- Empty and error states ------------------------------------------------------------- */

.oempty {
  display: grid;
  justify-items: center;
  gap: 10px;
  padding: 56px 24px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  text-align: center;
}

.oempty__icon {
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

.oempty__icon--brand {
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  color: #fff;
  box-shadow: var(--ot-shadow-glow-soft);
}

.oempty__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.oempty__text {
  max-width: 400px;
  margin: 0 0 6px;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

/* ---- Skeleton ------------------------------------------------------------------------------ */

.skel {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
  align-content: start;
  min-height: 340px;
  padding: 20px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  animation: text-in 500ms var(--ot-ease-out) backwards calc(var(--i) * 60ms);
}

.skel__head {
  display: flex;
  align-items: center;
  gap: 14px;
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

.skel__block--emblem {
  width: 62px;
  height: 62px;
  border-radius: 20px;
}

.skel__block--title {
  width: 55%;
  height: 12px;
}

.skel__block--sub {
  width: 35%;
  height: 9px;
}

.skel__block--row {
  height: 34px;
  border-radius: 10px;
}

.skel__block--short {
  width: 60%;
}

@keyframes shimmer {
  to {
    background-position: -200% 0;
  }
}

/* ---- Swap between views --------------------------------------------------------------------- */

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

/* ---- Responsive ------------------------------------------------------------------------------- */

@media (max-width: 900px) {
  .oh__stats {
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
  .oh__cover {
    height: 100px;
  }

  .oh__body {
    flex-direction: column;
    align-items: center;
    gap: 10px;
    padding: 0 18px 18px;
    text-align: center;
  }

  .oh__text {
    padding-top: 0;
  }

  .oh__subtitle {
    margin-inline: auto;
  }

  .oh__actions {
    justify-content: center;
  }

  .stat {
    padding: 14px 18px;
  }

  .obar__tabs,
  .obar__filters {
    flex: 1 1 auto;
  }

  .obar__tab,
  .chip {
    flex: 1;
    justify-content: center;
  }

  .obar__search {
    max-width: none;
    margin-inline-start: 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .oh__chart-inner,
  .oh__mesh,
  .oh__cover::after,
  .oh__orb {
    animation: none;
  }
}
</style>
