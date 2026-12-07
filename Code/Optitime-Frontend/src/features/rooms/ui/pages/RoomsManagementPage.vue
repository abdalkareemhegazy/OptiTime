<template>
  <AppShell :page-title="t('routes.roomsManagement')">
    <div class="hp">
      <!-- Hero -->
      <header class="hh">
        <div class="hh__cover" aria-hidden="true">
          <span class="hh__orb hh__orb--a"></span>
          <span class="hh__orb hh__orb--b"></span>
          <span class="hh__mesh"></span>
        </div>

        <div class="hh__body">
          <!-- A floor plan with a hall, a lab and a classroom, in three dimensions -->
          <div class="hh__plan" aria-hidden="true">
            <div class="hh__plan-inner">
              <span class="hh__slab"></span>
              <span class="hh__tile hh__tile--hall"></span>
              <span class="hh__tile hh__tile--lab"></span>
              <span class="hh__tile hh__tile--class"></span>
            </div>
          </div>

          <div class="hh__text">
            <h1 class="hh__title">{{ t(`${KEY}.title`) }}</h1>
            <p class="hh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
          </div>

          <div class="hh__actions">
            <AppActionButton
              v-if="can.create.value"
              icon="bi bi-plus-lg"
              variant="primary"
              @click="editor.openCreate()"
            >
              {{ t(`${KEY}.actions.newRoom`) }}
            </AppActionButton>
          </div>
        </div>

        <dl class="hh__stats">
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

      <!-- The largest class has nowhere to sit: no room in service holds it -->
      <button
        v-if="totals.biggestClassHomeless"
        type="button"
        class="alarm"
        @click="showLargestRooms"
      >
        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
        <span class="alarm__text">
          <strong>{{ t(`${KEY}.alarm.homelessTitle`, { count: totals.largestSection }) }}</strong>
          <span>{{ t(`${KEY}.alarm.homelessText`, { count: totals.largestRoom }) }}</span>
        </span>
        <span class="alarm__cta">{{ t(`${KEY}.alarm.showLargest`) }}</span>
      </button>

      <!-- Rooms the generator will never pick -->
      <button
        v-else-if="blockedCount > 0 && usage !== 'blocked'"
        type="button"
        class="alarm alarm--soft"
        @click="usage = 'blocked'"
      >
        <i class="bi bi-slash-circle-fill" aria-hidden="true"></i>
        <span class="alarm__text">
          <strong>{{ t(`${KEY}.alarm.blockedTitle`, { count: blockedCount }) }}</strong>
          <span>{{ t(`${KEY}.alarm.blockedText`) }}</span>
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
          :extra-label="t(`${KEY}.gate.labs`)"
          :groups="groups"
          icon="bi bi-door-open"
          shared-icon="bi bi-share"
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
          <div class="hbar">
            <div class="hbar__chips" role="group" :aria-label="t(`${KEY}.filters.label`)">
              <button
                v-for="option in USAGE_FILTERS"
                :key="option"
                type="button"
                class="chip"
                :class="{ 'is-on': usage === option }"
                :aria-pressed="usage === option ? 'true' : 'false'"
                @click="usage = option"
              >
                {{ t(`${KEY}.filters.${option}`) }}
                <span class="chip__count">{{ filterCount(option) }}</span>
              </button>
            </div>

            <label v-if="types.length > 1" class="hbar__select">
              <span class="visually-hidden">{{ t(`${KEY}.filters.type`) }}</span>
              <i class="bi bi-grid-3x3-gap" aria-hidden="true"></i>
              <select v-model="type" :aria-label="t(`${KEY}.filters.type`)">
                <option value="">{{ t(`${KEY}.filters.allTypes`) }}</option>
                <option v-for="option in types" :key="option.type" :value="option.type">
                  {{ t(`${KEY}.types.${option.type}`) }} ({{ option.count }})
                </option>
              </select>
              <i class="bi bi-chevron-down hbar__chev" aria-hidden="true"></i>
            </label>

            <label class="hbar__select">
              <span class="visually-hidden">{{ t(`${KEY}.filters.status`) }}</span>
              <i class="bi bi-activity" aria-hidden="true"></i>
              <select v-model="status" :aria-label="t(`${KEY}.filters.status`)">
                <option v-for="option in STATUS_FILTERS" :key="option" :value="option">
                  {{ t(`${KEY}.filters.status_${option}`) }}
                </option>
              </select>
              <i class="bi bi-chevron-down hbar__chev" aria-hidden="true"></i>
            </label>

            <label class="hbar__select">
              <span class="visually-hidden">{{ t(`${KEY}.sort.label`) }}</span>
              <i class="bi bi-sort-down" aria-hidden="true"></i>
              <select v-model="sort" :aria-label="t(`${KEY}.sort.label`)">
                <option v-for="option in SORTS" :key="option" :value="option">
                  {{ t(`${KEY}.sort.${option}`) }}
                </option>
              </select>
              <i class="bi bi-chevron-down hbar__chev" aria-hidden="true"></i>
            </label>

            <label class="hbar__search">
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
                class="hbar__clear"
                :aria-label="t(`${KEY}.search.clear`)"
                @click="search = ''"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </label>
          </div>

          <!-- Rooms -->
          <transition name="swap" mode="out-in">
            <section v-if="!can.view.value" key="forbidden" class="hempty">
              <span class="hempty__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
              <h2 class="hempty__title">{{ t(`${KEY}.empty.forbiddenTitle`) }}</h2>
              <p class="hempty__text">{{ t(`${KEY}.empty.forbiddenText`) }}</p>
            </section>

            <div v-else-if="!initialized && loading" key="loading" class="hgrid" aria-busy="true">
              <div v-for="n in 6" :key="n" class="skel" :style="{ '--i': n }">
                <span class="skel__block skel__block--art"></span>
                <span class="skel__lines">
                  <span class="skel__block skel__block--title"></span>
                  <span class="skel__block skel__block--sub"></span>
                  <span class="skel__block skel__block--bar"></span>
                </span>
              </div>
            </div>

            <section v-else-if="loadError && !views.length" key="error" class="hempty">
              <span class="hempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
              <h2 class="hempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
              <p class="hempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
              <AppActionButton icon="bi bi-arrow-clockwise" :loading="loading" @click="refresh">
                {{ t(`${KEY}.empty.retry`) }}
              </AppActionButton>
            </section>

            <div v-else-if="visible.length" key="list" class="hlist">
              <ul class="hgrid">
                <RoomCard
                  v-for="(view, index) in pageItems"
                  :key="view.id"
                  :can-delete="can.delete.value"
                  :index="index"
                  :view="view"
                  @delete="requestDelete(view)"
                  @open="editor.openRoom(view)"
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

            <section v-else key="empty" class="hempty">
              <span class="hempty__icon" :class="{ 'hempty__icon--brand': !filtered }">
                <i :class="filtered ? 'bi bi-search' : 'bi bi-door-open'" aria-hidden="true"></i>
              </span>
              <h2 class="hempty__title">
                {{ filtered ? t(`${KEY}.empty.searchTitle`) : t(`${KEY}.empty.noneTitle`) }}
              </h2>
              <p class="hempty__text">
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
                {{ t(`${KEY}.actions.newRoom`) }}
              </AppActionButton>
            </section>
          </transition>
        </div>
      </transition>
    </div>

    <RoomEditor
      :can-create-resource="can.createResource.value"
      :editor="editor"
      :faculties="faculties"
      @create-resource="openResourceDialog"
    />

    <!-- Equipment can be added without leaving the room panel -->
    <ResourceFormDialog
      :can-edit="can.createResource.value"
      :draft="resourceDraft"
      :is-editing="false"
      :open="resourceDialogOpen"
      @cancel="resourceDialogOpen = false"
      @save="saveResource"
      @update:location_ar="resourceDraft.location_ar = $event"
      @update:location_en="resourceDraft.location_en = $event"
      @update:name_ar="resourceDraft.name_ar = $event"
      @update:name_en="resourceDraft.name_en = $event"
      @update:notes_ar="resourceDraft.notes_ar = $event"
      @update:notes_en="resourceDraft.notes_en = $event"
      @update:quantity="resourceDraft.quantity = $event"
      @update:status="resourceDraft.status = $event"
      @update:type="resourceDraft.type = $event"
    />

    <RoomDeleteDialog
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
import { resourceErrorKey } from '@/features/resources/lib/resourceErrors'
import { useResourcesStore } from '@/features/resources/model/stores/resources.store'
import ResourceFormDialog from '@/features/resources/ui/components/ResourceFormDialog.vue'
import { roomErrorKey, scheduledSessionsFrom } from '@/features/rooms/lib/roomErrors'
import { useRoomEditor } from '@/features/rooms/model/composables/useRoomEditor'
import { useRoomsManagementPage } from '@/features/rooms/model/composables/useRoomsManagementPage'
import { useRoomsStore } from '@/features/rooms/model/stores/rooms.store'
import RoomCard from '@/features/rooms/ui/components/RoomCard.vue'
import RoomDeleteDialog from '@/features/rooms/ui/components/RoomDeleteDialog.vue'
import RoomEditor from '@/features/rooms/ui/components/RoomEditor.vue'

const KEY = 'pages.roomsManagement'
const USAGE_FILTERS = ['all', 'free', 'busy', 'empty', 'blocked']
const STATUS_FILTERS = ['all', 'available', 'maintenance', 'unavailable']
const SORTS = ['name', 'capacity', 'smallest', 'busiest', 'freest', 'type']
const PAGE_SIZE = 24

const { t, locale } = useI18n()
const isRtl = computed(() => locale.value === 'ar')
const toast = useToast()
const store = useRoomsStore()
const resourcesStore = useResourcesStore()

const {
  initialized,
  loading,
  loadError,
  facultyId,
  faculties,
  canGroupByFaculty,
  groups,
  refresh,
  resourceIndex,
  views,
  visible,
  totals,
  types,
  search,
  status,
  type,
  usage,
  sort,
  filtered,
  clearFilters,
  can,
} = useRoomsManagementPage()

/**
 * The boxes stand in for the list until a college is picked, and a page that
 * cannot group by college (no structure, or no permission to read it) skips
 * straight to the list as it always did.
 */
// A search looks across the whole university: with words in the box the
// college picker steps aside, or a result handed over from the top bar would
// land on the picker and look like nothing was found.
const showGateway = computed(
  () => canGroupByFaculty.value && !facultyId.value && !search.value.trim(),
)
const scopeName = computed(
  () => groups.value.find((group) => group.id === facultyId.value)?.name ?? '',
)

const editor = useRoomEditor({ resourceIndex, totals, canUpdate: can.update })

/** Out of service, or too small for every section: the generator skips both. */
const blockedCount = computed(() => totals.value.offline + totals.value.tooSmall)

const statCells = computed(() => [
  {
    key: 'rooms',
    icon: 'bi bi-door-open',
    label: t(`${KEY}.stats.rooms`),
    value: totals.value.all,
    note: t(`${KEY}.stats.seats`, { count: totals.value.seats }),
  },
  {
    key: 'week',
    icon: 'bi bi-calendar2-week',
    label: t(`${KEY}.stats.utilisation`),
    value: totals.value.utilisation,
    suffix: '%',
    note: t(`${KEY}.stats.slotsNote`, { count: totals.value.bookedHours }),
  },
  {
    key: 'labs',
    icon: 'bi bi-pc-display-horizontal',
    label: t(`${KEY}.stats.labs`),
    value: totals.value.labs,
  },
  {
    key: 'blocked',
    icon: 'bi bi-slash-circle',
    label: t(`${KEY}.stats.unusable`),
    value: blockedCount.value,
    tone: blockedCount.value ? 'danger' : '',
    note: t(`${KEY}.stats.idle`, { count: totals.value.idle }),
  },
])

function filterCount(option) {
  const counts = {
    all: totals.value.all,
    free: totals.value.free,
    busy: totals.value.busy,
    empty: totals.value.idle,
    blocked: blockedCount.value,
  }
  return counts[option] ?? 0
}

/** The alarm's answer: the biggest rooms first, nothing hiding them. */
function showLargestRooms() {
  clearFilters()
  sort.value = 'capacity'
}

/* ---- One page of rooms at a time ------------------------------------------------------ */

const { page, pageSize, total, from, to, pageItems, setPage, setPageSize, reset } = usePagination(
  () => visible.value,
  { pageSize: PAGE_SIZE, storageKey: 'rooms' },
)

watch([search, status, type, usage, sort], reset)

/* ---- Adding equipment without leaving the room panel ---------------------------------- */

const resourceDialogOpen = ref(false)
const resourceDraft = ref(resourcesStore.createEmptyDraft())

function openResourceDialog() {
  if (!can.createResource.value) return
  resourceDraft.value = {
    ...resourcesStore.createEmptyDraft(),
    quantity: 1,
    // Most equipment added from here lives in the room being edited.
    location_ar: editor.draft.location_ar,
    location_en: editor.draft.location_en,
  }
  resourceDialogOpen.value = true
}

async function saveResource() {
  if (!can.createResource.value) return
  try {
    const created = await resourcesStore.createResourceFromDraft(resourceDraft.value)
    if (!created) {
      toast.error(t('pages.resourcesManagement.errors.invalidForm'))
      return
    }
    resourceDialogOpen.value = false
    // Fit what was just added, so the panel carries on where it left off.
    editor.addResource(created.id)
    toast.success(t(`${KEY}.toasts.resourceCreated`))
  } catch (error) {
    toast.error(t(resourceErrorKey(error)))
  }
}

/* ---- Delete ------------------------------------------------------------------------------ */

const pendingDelete = ref(null)
const deleting = ref(false)
const deleteError = ref('')
const deleteSessions = ref(0)

function requestDelete(view) {
  pendingDelete.value = view
  deleteError.value = ''
  deleteSessions.value = view.sessions
}

async function confirmDelete() {
  if (!pendingDelete.value || deleting.value) return
  deleting.value = true
  deleteError.value = ''
  try {
    await store.deleteRoom(pendingDelete.value.id)
    toast.success(t(`${KEY}.toasts.deleted`))
    pendingDelete.value = null
    // The equipment fitted there is spare again.
    resourcesStore.refresh()
  } catch (error) {
    // The server refuses a room that still holds lectures; say how many.
    const record = scheduledSessionsFrom(error)
    if (record) deleteSessions.value = record.sessions
    deleteError.value = t(roomErrorKey(error, 'delete'))
  } finally {
    deleting.value = false
  }
}
</script>

<style scoped>
/* ---- One college's list, and the way back out ------------------------- */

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

.hp {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

/* ---- Hero ------------------------------------------------------------------------------- */

.hh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #eef2ff, #e0e7ff 58%, #c7d2fe);
  box-shadow: var(--ot-shadow-sm);
}

.hh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.hh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(8px);
}

.hh__orb--a {
  inset-block-start: -110px;
  inset-inline-end: -60px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(79, 70, 229, 0.28), transparent 70%);
  animation: drift 13s var(--ot-ease-in-out) infinite;
}

.hh__orb--b {
  inset-block-end: -140px;
  inset-inline-start: 12%;
  width: 250px;
  height: 250px;
  background: radial-gradient(circle at 60% 40%, rgba(217, 119, 6, 0.16), transparent 70%);
  animation: drift 17s var(--ot-ease-in-out) infinite reverse;
}

@keyframes drift {
  50% {
    transform: translate3d(-22px, 16px, 0) scale(1.08);
  }
}

.hh__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #4338ca 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #4338ca 8%, transparent) 1px, transparent 1px);
  background-size: 30px 30px;
  mask-image: radial-gradient(circle at 85% 6%, #000, transparent 70%);
}

.hh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

/* ---- The floor plan, in three dimensions ---------------------------------------------- */

.hh__plan {
  flex: none;
  width: 96px;
  height: 82px;
  perspective: 640px;
}

.hh__plan-inner {
  position: relative;
  width: 100%;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(58deg) rotateZ(-42deg);
  animation: plan-in 900ms var(--ot-ease-out) backwards;
}

@keyframes plan-in {
  from {
    opacity: 0;
    transform: rotateX(58deg) rotateZ(-42deg) translateZ(-44px);
  }
}

/* Centred with inset and auto margins, so it sits right in both directions. */
.hh__slab,
.hh__tile {
  position: absolute;
  inset: 0;
  margin: auto;
}

.hh__slab {
  width: 82px;
  height: 82px;
  border-radius: 8px;
  background-color: #eef2ff;
  background-image:
    linear-gradient(rgba(67, 56, 202, 0.2) 1px, transparent 1px),
    linear-gradient(90deg, rgba(67, 56, 202, 0.2) 1px, transparent 1px);
  background-size: 14px 14px;
  box-shadow: 0 16px 30px rgba(49, 46, 129, 0.24);
}

.hh__tile {
  border-radius: 6px;
  box-shadow: 0 10px 18px rgba(49, 46, 129, 0.28);
}

.hh__tile--hall {
  width: 38px;
  height: 30px;
  background: linear-gradient(135deg, #fbbf24, #d97706);
  transform: translate3d(-15px, -19px, 26px);
  animation: tile-lift 6s var(--ot-ease-in-out) infinite;
}

.hh__tile--lab {
  width: 26px;
  height: 26px;
  background: linear-gradient(135deg, #a78bfa, #7c3aed);
  transform: translate3d(21px, -11px, 16px);
}

.hh__tile--class {
  width: 30px;
  height: 24px;
  background: linear-gradient(135deg, #818cf8, #4f46e5);
  transform: translate3d(3px, 21px, 9px);
}

@keyframes tile-lift {
  50% {
    transform: translate3d(-15px, -19px, 34px);
  }
}

.hh__text {
  flex: 1;
  min-width: 0;
}

.hh__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 900;
  color: #1e1b4b;
  letter-spacing: -0.01em;
}

.hh__subtitle {
  margin: 5px 0 0;
  max-width: 62ch;
  font-size: var(--ot-t-sm);
  color: #3730a3;
  line-height: 1.6;
}

.hh__actions {
  flex: none;
}

/* ---- Stats -------------------------------------------------------------------------------- */

.hh__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #4338ca 14%, transparent);
  background: color-mix(in srgb, #4338ca 14%, transparent);
}

.stat {
  padding: 13px 20px;
  background: color-mix(in srgb, #eef2ff 78%, transparent);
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
  color: #4338ca;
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
  color: #1e1b4b;
  font-variant-numeric: tabular-nums;
}

.stat__value--brand {
  color: #4338ca;
}

.stat__value--danger {
  color: #be123c;
}

.stat__value small {
  font-size: 0.64rem;
  font-weight: 700;
  color: #4338ca;
  opacity: 0.85;
}

@media (max-width: 900px) {
  .hh__body {
    flex-wrap: wrap;
  }

  .hh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 560px) {
  .hh__body {
    padding: 18px;
  }

  .hh__plan {
    display: none;
  }

  .hh__actions {
    width: 100%;
  }

  .stat {
    padding: 11px 14px;
  }
}

/* ---- Alarm -------------------------------------------------------------------------------- */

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

.alarm--soft {
  border-color: color-mix(in srgb, var(--ot-amber) 34%, transparent);
  background: color-mix(in srgb, var(--ot-amber) 8%, var(--ot-surface));
  color: #b45309;
}

.alarm--soft:hover {
  background: color-mix(in srgb, var(--ot-amber) 12%, var(--ot-surface));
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

/* ---- Filter bar ----------------------------------------------------------------------------- */

.hbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

/* The chips wrap rather than scroll: every option stays visible on a phone. */
.hbar__chips {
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
  border-color: color-mix(in srgb, var(--ot-brand-500) 45%, var(--ot-border));
  color: var(--ot-text);
}

.chip.is-on {
  border-color: transparent;
  background: #4338ca;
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

.hbar__select {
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

.hbar__select:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-brand-500) 17%, transparent);
}

.hbar__select > i:first-of-type {
  position: absolute;
  inset-inline-start: 12px;
  color: var(--ot-text-faint);
  font-size: 12px;
  pointer-events: none;
}

.hbar__select select {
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

.hbar__select select:focus {
  outline: none;
}

.hbar__chev {
  position: absolute;
  inset-inline-end: 11px;
  color: var(--ot-text-faint);
  font-size: 10px;
  pointer-events: none;
}

.hbar__search {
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

.hbar__search:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-brand-500) 17%, transparent);
}

.hbar__search > i {
  position: absolute;
  inset-inline-start: 13px;
  color: var(--ot-text-faint);
  font-size: 12px;
  pointer-events: none;
}

.hbar__search input {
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

.hbar__search input:focus {
  outline: none;
}

.hbar__search input::-webkit-search-cancel-button {
  display: none;
}

.hbar__clear {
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

.hbar__clear:hover {
  background: var(--ot-border);
  color: var(--ot-text);
}

/* ---- Room grid -------------------------------------------------------------------------------- */

.hlist {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.hgrid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(300px, 100%), 1fr));
  gap: 14px;
  margin: 0;
  padding: 0;
  list-style: none;
}

/* ---- Loading skeleton -------------------------------------------------------------------------- */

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
  flex: none;
  width: 58px;
  height: 58px;
  border-radius: var(--ot-r-md);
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
  height: 9px;
  margin-top: 4px;
}

/* ---- Empty, error, no access --------------------------------------------------------------------- */

.hempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
}

.hempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.hempty__icon--brand {
  background: color-mix(in srgb, var(--ot-brand-500) 13%, transparent);
  color: var(--ot-brand-700);
}

.hempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.hempty__text {
  margin: 0 0 6px;
  max-width: 46ch;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  line-height: 1.6;
}

/* ---- Motion ---------------------------------------------------------------------------------------- */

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
  .hh__orb,
  .hh__plan-inner,
  .hh__tile--hall,
  .skel__block {
    animation: none;
  }
}
</style>
