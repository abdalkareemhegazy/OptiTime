<template>
  <AppShell :page-title="t('routes.resourcesManagement')">
    <div class="rp">
      <!-- Hero -->
      <header class="rh">
        <div class="rh__cover" aria-hidden="true">
          <span class="rh__orb rh__orb--a"></span>
          <span class="rh__orb rh__orb--b"></span>
          <span class="rh__mesh"></span>
        </div>

        <div class="rh__body">
          <!-- A stack of crates, in three dimensions -->
          <div class="rh__stack" aria-hidden="true">
            <div class="rh__stack-inner">
              <span class="rh__crate rh__crate--3"></span>
              <span class="rh__crate rh__crate--2"></span>
              <span class="rh__crate rh__crate--1">
                <i class="bi bi-boxes rh__face"></i>
              </span>
            </div>
          </div>

          <div class="rh__text">
            <h1 class="rh__title">{{ t(`${KEY}.title`) }}</h1>
            <p class="rh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
          </div>

          <div class="rh__actions">
            <AppActionButton
              v-if="can.create.value"
              icon="bi bi-plus-lg"
              variant="primary"
              @click="editor.openCreate()"
            >
              {{ t(`${KEY}.actions.newResource`) }}
            </AppActionButton>
          </div>
        </div>

        <dl class="rh__stats">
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

      <!-- Stock that disagrees with the rooms, or a catalogue entry with no units -->
      <button
        v-if="totals.problems > 0 && stock !== 'problem'"
        type="button"
        class="alarm"
        @click="stock = 'problem'"
      >
        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
        <span class="alarm__text">
          <strong>{{ t(`${KEY}.alarm.title`, { count: totals.problems }) }}</strong>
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
          :extra-label="t(`${KEY}.gate.outOfService`)"
          :groups="groups"
          icon="bi bi-projector"
          shared-icon="bi bi-box-seam"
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
          <div class="rbar">
            <div class="rbar__chips" role="group" :aria-label="t(`${KEY}.filters.label`)">
              <button
                v-for="option in STOCK_FILTERS"
                :key="option"
                type="button"
                class="chip"
                :class="{ 'is-on': stock === option }"
                :aria-pressed="stock === option ? 'true' : 'false'"
                @click="stock = option"
              >
                {{ t(`${KEY}.filters.${option}`) }}
                <span v-if="filterCount(option) !== null" class="chip__count">{{
                  filterCount(option)
                }}</span>
              </button>
            </div>

            <label v-if="types.length > 1" class="rbar__select">
              <span class="visually-hidden">{{ t(`${KEY}.filters.type`) }}</span>
              <i class="bi bi-tag" aria-hidden="true"></i>
              <select v-model="type" :aria-label="t(`${KEY}.filters.type`)">
                <option value="">{{ t(`${KEY}.filters.allTypes`) }}</option>
                <option v-for="option in types" :key="option.type" :value="option.type">
                  {{ option.type }} ({{ option.count }})
                </option>
              </select>
              <i class="bi bi-chevron-down rbar__chev" aria-hidden="true"></i>
            </label>

            <label class="rbar__select">
              <span class="visually-hidden">{{ t(`${KEY}.filters.status`) }}</span>
              <i class="bi bi-activity" aria-hidden="true"></i>
              <select v-model="status" :aria-label="t(`${KEY}.filters.status`)">
                <option v-for="option in STATUS_FILTERS" :key="option" :value="option">
                  {{ t(`${KEY}.filters.status_${option}`) }}
                </option>
              </select>
              <i class="bi bi-chevron-down rbar__chev" aria-hidden="true"></i>
            </label>

            <label class="rbar__select">
              <span class="visually-hidden">{{ t(`${KEY}.sort.label`) }}</span>
              <i class="bi bi-sort-down" aria-hidden="true"></i>
              <select v-model="sort" :aria-label="t(`${KEY}.sort.label`)">
                <option v-for="option in SORTS" :key="option" :value="option">
                  {{ t(`${KEY}.sort.${option}`) }}
                </option>
              </select>
              <i class="bi bi-chevron-down rbar__chev" aria-hidden="true"></i>
            </label>

            <label class="rbar__search">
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
                class="rbar__clear"
                :aria-label="t(`${KEY}.search.clear`)"
                @click="search = ''"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </label>
          </div>

          <!-- Inventory -->
          <transition name="swap" mode="out-in">
            <div v-if="!initialized && loading" key="loading" class="rgrid" aria-busy="true">
              <div v-for="n in 6" :key="n" class="skel" :style="{ '--i': n }">
                <span class="skel__block skel__block--art"></span>
                <span class="skel__lines">
                  <span class="skel__block skel__block--title"></span>
                  <span class="skel__block skel__block--sub"></span>
                  <span class="skel__block skel__block--bar"></span>
                </span>
              </div>
            </div>

            <section v-else-if="loadError && !views.length" key="error" class="rempty">
              <span class="rempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
              <h2 class="rempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
              <p class="rempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
              <AppActionButton icon="bi bi-arrow-clockwise" :loading="loading" @click="refresh">
                {{ t(`${KEY}.empty.retry`) }}
              </AppActionButton>
            </section>

            <div v-else-if="visible.length" key="list" class="rlist">
              <ul class="rgrid">
                <ResourceCard
                  v-for="(view, index) in pageItems"
                  :key="view.id"
                  :can-delete="can.delete.value"
                  :index="index"
                  :view="view"
                  @delete="requestDelete(view)"
                  @open="editor.openResource(view)"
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

            <section v-else key="empty" class="rempty">
              <span class="rempty__icon" :class="{ 'rempty__icon--brand': !filtered }">
                <i :class="filtered ? 'bi bi-search' : 'bi bi-boxes'" aria-hidden="true"></i>
              </span>
              <h2 class="rempty__title">
                {{ filtered ? t(`${KEY}.empty.searchTitle`) : t(`${KEY}.empty.noneTitle`) }}
              </h2>
              <p class="rempty__text">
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
                {{ t(`${KEY}.actions.newResource`) }}
              </AppActionButton>
            </section>
          </transition>
        </div>
      </transition>
    </div>

    <ResourceEditor :editor="editor" :faculties="faculties" />

    <ResourceDeleteDialog
      :busy="deleting"
      :error="deleteError"
      :rooms="deleteRooms"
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
import { installedRoomsFrom, resourceErrorKey } from '@/features/resources/lib/resourceErrors'
import { useResourceEditor } from '@/features/resources/model/composables/useResourceEditor'
import { useResourcesManagementPage } from '@/features/resources/model/composables/useResourcesManagementPage'
import { useResourcesStore } from '@/features/resources/model/stores/resources.store'
import ResourceCard from '@/features/resources/ui/components/ResourceCard.vue'
import ResourceDeleteDialog from '@/features/resources/ui/components/ResourceDeleteDialog.vue'
import ResourceEditor from '@/features/resources/ui/components/ResourceEditor.vue'

const KEY = 'pages.resourcesManagement'
const STOCK_FILTERS = ['all', 'spare', 'full', 'idle', 'problem']
const STATUS_FILTERS = ['all', 'available', 'maintenance', 'unavailable']
const SORTS = ['name', 'type', 'quantity', 'spare', 'deployed']
const PAGE_SIZE = 24

const { t, locale } = useI18n()
const isRtl = computed(() => locale.value === 'ar')
const toast = useToast()
const store = useResourcesStore()

const {
  initialized,
  facultyId,
  faculties,
  canGroupByFaculty,
  groups,
  loading,
  loadError,
  refresh,
  roomIndex,
  views,
  visible,
  totals,
  types,
  search,
  status,
  stock,
  type,
  sort,
  filtered,
  clearFilters,
  can,
} = useResourcesManagementPage()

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

const editor = useResourceEditor({ roomIndex, canUpdate: can.update })

const statCells = computed(() => [
  {
    key: 'kinds',
    icon: 'bi bi-boxes',
    label: t(`${KEY}.stats.kinds`),
    value: totals.value.all,
    note: t(`${KEY}.stats.units`, { count: totals.value.units }),
  },
  {
    key: 'deployed',
    icon: 'bi bi-door-closed',
    label: t(`${KEY}.stats.deployed`),
    value: totals.value.deployed,
  },
  {
    key: 'spare',
    icon: 'bi bi-inboxes',
    label: t(`${KEY}.stats.spare`),
    value: totals.value.spare,
    note: t(`${KEY}.stats.acrossKinds`, { count: totals.value.withSpare }),
  },
  {
    key: 'down',
    icon: 'bi bi-tools',
    label: t(`${KEY}.stats.outOfService`),
    value: totals.value.down,
    tone: totals.value.down ? 'warn' : '',
  },
])

function filterCount(option) {
  const counts = {
    all: totals.value.all,
    spare: totals.value.withSpare,
    full: totals.value.full,
    idle: totals.value.idle,
    problem: totals.value.problems,
  }
  return counts[option] ?? null
}

/* ---- One page of equipment at a time ------------------------------------------------ */

const { page, pageSize, total, from, to, pageItems, setPage, setPageSize, reset } = usePagination(
  () => visible.value,
  { pageSize: PAGE_SIZE, storageKey: 'resources' },
)

watch([search, status, stock, type, sort], reset)

/* ---- Delete --------------------------------------------------------------------------- */

const pendingDelete = ref(null)
const deleting = ref(false)
const deleteError = ref('')
const deleteRooms = ref(0)

function requestDelete(view) {
  pendingDelete.value = view
  deleteError.value = ''
  deleteRooms.value = view.roomsCount
}

async function confirmDelete() {
  if (!pendingDelete.value || deleting.value) return
  deleting.value = true
  deleteError.value = ''
  try {
    await store.deleteResource(pendingDelete.value.id)
    toast.success(t(`${KEY}.toasts.deleted`))
    pendingDelete.value = null
  } catch (error) {
    // The server refuses equipment still installed in rooms; say how many.
    const rooms = installedRoomsFrom(error)
    if (rooms !== null) deleteRooms.value = rooms
    deleteError.value = t(resourceErrorKey(error, 'delete'))
  } finally {
    deleting.value = false
  }
}
</script>

<style scoped>
/* ---- One college's inventory, and the way back out --------------------- */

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

.rp {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

/* ---- Hero ------------------------------------------------------------------------- */

.rh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #f5f3ff, #ede9fe 58%, #ddd6fe);
  box-shadow: var(--ot-shadow-sm);
}

.rh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.rh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(8px);
}

.rh__orb--a {
  inset-block-start: -110px;
  inset-inline-end: -60px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(124, 58, 237, 0.28), transparent 70%);
  animation: drift 13s var(--ot-ease-in-out) infinite;
}

.rh__orb--b {
  inset-block-end: -140px;
  inset-inline-start: 12%;
  width: 250px;
  height: 250px;
  background: radial-gradient(circle at 60% 40%, rgba(8, 145, 178, 0.16), transparent 70%);
  animation: drift 17s var(--ot-ease-in-out) infinite reverse;
}

@keyframes drift {
  50% {
    transform: translate3d(-22px, 16px, 0) scale(1.08);
  }
}

.rh__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #6d28d9 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #6d28d9 8%, transparent) 1px, transparent 1px);
  background-size: 30px 30px;
  mask-image: radial-gradient(circle at 85% 6%, #000, transparent 70%);
}

.rh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

/* ---- The crate stack, in three dimensions -------------------------------------------- */

.rh__stack {
  flex: none;
  width: 84px;
  height: 76px;
  perspective: 640px;
}

.rh__stack-inner {
  position: relative;
  width: 100%;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(58deg) rotateZ(-40deg);
  animation: stack-in 900ms var(--ot-ease-out) backwards;
}

@keyframes stack-in {
  from {
    opacity: 0;
    transform: rotateX(58deg) rotateZ(-40deg) translateZ(-44px);
  }
}

.rh__crate {
  position: absolute;
  inset-inline-start: 50%;
  inset-block-start: 50%;
  width: 58px;
  height: 58px;
  margin: -29px 0 0 -29px;
  display: grid;
  place-items: center;
  border-radius: 8px;
  box-shadow: 0 12px 26px rgba(76, 29, 149, 0.26);
}

.rh__crate--1 {
  background: linear-gradient(135deg, #a78bfa, #7c3aed);
  transform: translateZ(24px);
  animation: hover-1 6s var(--ot-ease-in-out) infinite;
}

.rh__crate--2 {
  background: linear-gradient(135deg, #8b5cf6, #6d28d9);
  transform: translateZ(11px);
  opacity: 0.85;
}

.rh__crate--3 {
  background: linear-gradient(135deg, #7c3aed, #5b21b6);
  transform: translateZ(-2px);
  opacity: 0.62;
}

@keyframes hover-1 {
  50% {
    transform: translateZ(32px);
  }
}

.rh__face {
  font-size: 20px;
  color: #fff;
  transform: rotateZ(40deg) rotateX(-58deg);
}

.rh__text {
  flex: 1;
  min-width: 0;
}

.rh__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 900;
  color: #2e1065;
  letter-spacing: -0.01em;
}

.rh__subtitle {
  margin: 5px 0 0;
  max-width: 62ch;
  font-size: var(--ot-t-sm);
  color: #5b21b6;
  line-height: 1.6;
}

.rh__actions {
  flex: none;
}

/* ---- Stats ---------------------------------------------------------------------------- */

.rh__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #6d28d9 14%, transparent);
  background: color-mix(in srgb, #6d28d9 14%, transparent);
}

.stat {
  padding: 13px 20px;
  background: color-mix(in srgb, #f5f3ff 78%, transparent);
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
  color: #6d28d9;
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
  color: #2e1065;
  font-variant-numeric: tabular-nums;
}

.stat__value--brand {
  color: #6d28d9;
}

.stat__value--warn {
  color: #b45309;
}

.stat__value small {
  font-size: 0.64rem;
  font-weight: 700;
  color: #6d28d9;
  opacity: 0.85;
}

@media (max-width: 900px) {
  .rh__body {
    flex-wrap: wrap;
  }

  .rh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 560px) {
  .rh__stack {
    display: none;
  }

  .rh__actions {
    width: 100%;
  }
}

/* ---- Alarm ------------------------------------------------------------------------------ */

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

/* ---- Filter bar --------------------------------------------------------------------------- */

.rbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.rbar__chips {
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
  border-color: color-mix(in srgb, #7c3aed 45%, var(--ot-border));
  color: var(--ot-text);
}

.chip.is-on {
  border-color: transparent;
  background: #6d28d9;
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

.rbar__select {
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

.rbar__select:focus-within {
  border-color: #7c3aed;
  box-shadow: 0 0 0 3px color-mix(in srgb, #7c3aed 17%, transparent);
}

.rbar__select > i:first-of-type {
  position: absolute;
  inset-inline-start: 12px;
  color: var(--ot-text-faint);
  font-size: 12px;
  pointer-events: none;
}

.rbar__select select {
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

.rbar__select select:focus {
  outline: none;
}

.rbar__chev {
  position: absolute;
  inset-inline-end: 11px;
  color: var(--ot-text-faint);
  font-size: 10px;
  pointer-events: none;
}

.rbar__search {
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

.rbar__search:focus-within {
  border-color: #7c3aed;
  box-shadow: 0 0 0 3px color-mix(in srgb, #7c3aed 17%, transparent);
}

.rbar__search > i {
  position: absolute;
  inset-inline-start: 13px;
  color: var(--ot-text-faint);
  font-size: 12px;
  pointer-events: none;
}

.rbar__search input {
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

.rbar__search input:focus {
  outline: none;
}

.rbar__search input::-webkit-search-cancel-button {
  display: none;
}

.rbar__clear {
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

.rbar__clear:hover {
  background: var(--ot-border);
  color: var(--ot-text);
}

/* ---- Inventory grid ------------------------------------------------------------------------ */

.rlist {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.rgrid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(290px, 1fr));
  gap: 14px;
  margin: 0;
  padding: 0;
  list-style: none;
}

/* ---- Loading skeleton ----------------------------------------------------------------------- */

.skel {
  display: flex;
  gap: 14px;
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

.skel__lines {
  flex: 1;
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 7px;
  align-content: start;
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

.skel__block--art {
  width: 56px;
  height: 56px;
  border-radius: var(--ot-r-md);
  flex: none;
}

.skel__block--title {
  width: 55%;
  height: 11px;
}

.skel__block--sub {
  width: 35%;
  height: 9px;
}

.skel__block--bar {
  width: 100%;
  height: 8px;
  margin-top: 4px;
}

/* ---- Empty and error ------------------------------------------------------------------------- */

.rempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
}

.rempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.rempty__icon--brand {
  background: color-mix(in srgb, #7c3aed 13%, transparent);
  color: #6d28d9;
}

.rempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.rempty__text {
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
  .rh__orb,
  .rh__stack-inner,
  .rh__crate--1,
  .skel__block {
    animation: none;
  }
}
</style>
