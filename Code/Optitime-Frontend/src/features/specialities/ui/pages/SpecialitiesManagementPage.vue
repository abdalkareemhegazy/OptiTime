<template>
  <AppShell :page-title="t('routes.specialitiesManagement')">
    <div class="sp">
      <!-- Hero -->
      <header class="sh">
        <div class="sh__cover" aria-hidden="true">
          <span class="sh__orb sh__orb--a"></span>
          <span class="sh__orb sh__orb--b"></span>
          <span class="sh__mesh"></span>
        </div>

        <div class="sh__body">
          <!-- A medallion, turning in three dimensions -->
          <div class="sh__medal" aria-hidden="true">
            <div class="sh__medal-inner">
              <span class="sh__plate sh__plate--back"></span>
              <span class="sh__plate sh__plate--mid"></span>
              <span class="sh__plate sh__plate--front">
                <i class="bi bi-award-fill"></i>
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
              icon="bi bi-plus-lg"
              variant="primary"
              @click="editor.openCreate()"
            >
              {{ t(`${KEY}.actions.newSpeciality`) }}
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
              <AppCountUp :delay="index * 80" :value="stat.value" />
              <small v-if="stat.note">{{ stat.note }}</small>
            </dd>
          </div>
        </dl>
      </header>

      <!-- Switched off, yet people still teach under them -->
      <button
        v-if="totals.stranded > 0 && state !== 'stranded'"
        type="button"
        class="alarm"
        @click="state = 'stranded'"
      >
        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
        <span class="alarm__text">
          <strong>{{ t(`${KEY}.alarm.title`, { count: totals.stranded }) }}</strong>
          <span>{{ t(`${KEY}.alarm.text`) }}</span>
        </span>
        <span class="alarm__cta">{{ t(`${KEY}.alarm.show`) }}</span>
      </button>

      <!-- Filters -->
      <div class="sbar">
        <div class="sbar__chips" role="group" :aria-label="t(`${KEY}.filters.label`)">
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
        <section v-if="!can.view.value" key="forbidden" class="sempty">
          <span class="sempty__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
          <h2 class="sempty__title">{{ t(`${KEY}.empty.forbiddenTitle`) }}</h2>
          <p class="sempty__text">{{ t(`${KEY}.empty.forbiddenText`) }}</p>
        </section>

        <div v-else-if="!initialized && loading" key="loading" class="sgrid" aria-busy="true">
          <div v-for="n in 6" :key="n" class="skel" :style="{ '--i': n }">
            <span class="skel__block skel__block--badge"></span>
            <span class="skel__block skel__block--title"></span>
            <span class="skel__block skel__block--sub"></span>
            <span class="skel__block skel__block--row"></span>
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

        <div v-else-if="visible.length" key="list" class="slist">
          <ul class="sgrid">
            <SpecialityCard
              v-for="(view, index) in pageItems"
              :key="view.id"
              :can-delete="can.delete.value"
              :index="index"
              :view="view"
              @delete="requestDelete(view)"
              @open="editor.openSpeciality(view)"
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
            <i :class="filtered ? 'bi bi-search' : 'bi bi-award'" aria-hidden="true"></i>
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
            icon="bi bi-plus-lg"
            variant="primary"
            @click="editor.openCreate()"
          >
            {{ t(`${KEY}.actions.newSpeciality`) }}
          </AppActionButton>
        </section>
      </transition>
    </div>

    <SpecialityEditor :editor="editor" />

    <SpecialityDeleteDialog
      :busy="deleting"
      :error="deleteError"
      :refusal="deleteRefusal"
      :target="pendingDelete"
      :targets="deleteTargets"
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
import { specialityErrorKey, staffFrom } from '@/features/specialities/lib/specialityErrors'
import { useSpecialityEditor } from '@/features/specialities/model/composables/useSpecialityEditor'
import { useSpecialitiesManagementPage } from '@/features/specialities/model/composables/useSpecialitiesManagementPage'
import { useSpecialitiesStore } from '@/features/specialities/model/stores/specialities.store'
import SpecialityCard from '@/features/specialities/ui/components/SpecialityCard.vue'
import SpecialityDeleteDialog from '@/features/specialities/ui/components/SpecialityDeleteDialog.vue'
import SpecialityEditor from '@/features/specialities/ui/components/SpecialityEditor.vue'

const KEY = 'pages.specialitiesManagement'
const STATE_FILTERS = ['all', 'staffed', 'empty', 'retired', 'stranded']
const SORTS = ['code', 'name', 'staff', 'sections']
const PAGE_SIZE = 24

const { t } = useI18n()
const toast = useToast()
const store = useSpecialitiesStore()

const {
  initialized,
  loading,
  loadError,
  refresh,
  specialities,
  views,
  visible,
  totals,
  search,
  state,
  sort,
  filtered,
  clearFilters,
  targetsFor,
  can,
} = useSpecialitiesManagementPage()

const editor = useSpecialityEditor({ specialities, canUpdate: can.update })

const statCells = computed(() => [
  {
    key: 'specialities',
    icon: 'bi bi-award',
    label: t(`${KEY}.stats.specialities`),
    value: totals.value.all,
    note: t(`${KEY}.stats.staffedNote`, { count: totals.value.staffed }),
  },
  {
    key: 'staff',
    icon: 'bi bi-people',
    label: t(`${KEY}.stats.staff`),
    value: totals.value.instructors,
    note: t(`${KEY}.stats.staffNote`, { count: totals.value.activeInstructors }),
  },
  {
    key: 'sections',
    icon: 'bi bi-diagram-3',
    label: t(`${KEY}.stats.sections`),
    value: totals.value.sections,
    note: t(`${KEY}.stats.sectionsNote`),
  },
  {
    key: 'stranded',
    icon: 'bi bi-exclamation-octagon',
    label: t(`${KEY}.stats.stranded`),
    value: totals.value.stranded,
    tone: totals.value.stranded ? 'danger' : '',
  },
])

function filterCount(option) {
  return {
    all: totals.value.all,
    staffed: totals.value.staffed,
    empty: totals.value.empty,
    retired: totals.value.retired,
    stranded: totals.value.stranded,
  }[option]
}

/* ---- One page of specialities at a time ------------------------------------------------- */

const { page, pageSize, total, from, to, pageItems, setPage, setPageSize, reset } = usePagination(
  () => visible.value,
  { pageSize: PAGE_SIZE, storageKey: 'specialities' },
)

watch([search, state, sort], reset)

/* ---- Delete, which is really a move when anybody teaches under it ------------------------ */

const pendingDelete = ref(null)
const deleting = ref(false)
const deleteError = ref('')
const deleteRefusal = ref(null)

const deleteTargets = computed(() =>
  pendingDelete.value ? targetsFor(pendingDelete.value.id) : [],
)

function requestDelete(view) {
  pendingDelete.value = view
  deleteError.value = ''
  deleteRefusal.value = null
}

async function confirmDelete(moveTo) {
  if (!pendingDelete.value || deleting.value) return
  deleting.value = true
  deleteError.value = ''
  try {
    const moved = await store.deleteSpeciality(pendingDelete.value.id, { moveTo })
    toast.success(t(`${KEY}.toasts.deleted`))
    if (moved > 0) toast.info(t(`${KEY}.toasts.moved`, { count: moved }))
    pendingDelete.value = null
  } catch (error) {
    // The server refuses while teaching staff are still standing on it.
    deleteRefusal.value = staffFrom(error)
    deleteError.value = t(specialityErrorKey(error, 'delete'))
  } finally {
    deleting.value = false
  }
}
</script>

<style scoped>
.sp {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

/* ---- Hero ------------------------------------------------------------------------------- */

.sh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #faf5ff, #f3e8ff 58%, #ddd6fe);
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
  background: radial-gradient(circle at 35% 35%, rgba(124, 58, 237, 0.26), transparent 70%);
  animation: drift 13s var(--ot-ease-in-out) infinite;
}

.sh__orb--b {
  inset-block-end: -140px;
  inset-inline-start: 12%;
  width: 250px;
  height: 250px;
  background: radial-gradient(circle at 60% 40%, rgba(236, 72, 153, 0.14), transparent 70%);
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
    linear-gradient(color-mix(in srgb, #6d28d9 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #6d28d9 8%, transparent) 1px, transparent 1px);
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

/* ---- The medallion, in three dimensions --------------------------------------------- */

.sh__medal {
  flex: none;
  width: 96px;
  height: 90px;
  perspective: 700px;
}

.sh__medal-inner {
  position: relative;
  width: 100%;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(16deg) rotateY(-20deg);
  animation: medal-in 900ms var(--ot-ease-out) backwards;
}

@keyframes medal-in {
  from {
    opacity: 0;
    transform: rotateX(16deg) rotateY(-20deg) translateZ(-50px);
  }
}

/* Centred with inset and auto margins, so the stack sits right in both directions. */
.sh__plate {
  position: absolute;
  inset: 0;
  margin: auto;
  width: 66px;
  height: 66px;
  border-radius: 20px;
  box-shadow: 0 14px 26px rgba(76, 29, 149, 0.26);
}

.sh__plate--back {
  background: linear-gradient(135deg, #c4b5fd, #8b5cf6);
  transform: translateZ(-22px) rotate(-14deg);
  opacity: 0.75;
}

.sh__plate--mid {
  background: linear-gradient(135deg, #a78bfa, #7c3aed);
  transform: translateZ(-10px) rotate(-7deg);
  opacity: 0.9;
}

.sh__plate--front {
  display: grid;
  place-items: center;
  background: linear-gradient(135deg, #ede9fe, #a78bfa);
  color: #4c1d95;
  font-size: 26px;
  transform: translateZ(6px);
  animation: medal-turn 7s var(--ot-ease-in-out) infinite;
}

@keyframes medal-turn {
  50% {
    transform: translateZ(16px) rotate(6deg);
  }
}

.sh__text {
  flex: 1;
  min-width: 0;
}

.sh__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 900;
  color: #2e1065;
  letter-spacing: -0.01em;
}

.sh__subtitle {
  margin: 5px 0 0;
  max-width: 64ch;
  font-size: var(--ot-t-sm);
  color: #5b21b6;
  line-height: 1.6;
}

.sh__actions {
  flex: none;
}

/* ---- Stats ------------------------------------------------------------------------------ */

.sh__stats {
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
  background: color-mix(in srgb, #faf5ff 78%, transparent);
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
  flex-wrap: wrap;
  align-items: baseline;
  gap: 2px 7px;
  margin: 3px 0 0;
  font-size: var(--ot-t-lg);
  font-weight: 900;
  color: #2e1065;
  font-variant-numeric: tabular-nums;
}

.stat__value--brand {
  color: #6d28d9;
}

.stat__value--danger {
  color: #be123c;
}

.stat__value small {
  font-size: 0.64rem;
  font-weight: 700;
  color: #6d28d9;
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
  .sh__body {
    padding: 18px;
  }

  .sh__medal {
    display: none;
  }

  .sh__actions {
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

/* ---- Filter bar ---------------------------------------------------------------------------- */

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

.sbar__select {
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

.sbar__select:focus-within {
  border-color: #7c3aed;
  box-shadow: 0 0 0 3px color-mix(in srgb, #7c3aed 17%, transparent);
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
  min-width: min(200px, 100%);
  height: 34px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.sbar__search:focus-within {
  border-color: #7c3aed;
  box-shadow: 0 0 0 3px color-mix(in srgb, #7c3aed 17%, transparent);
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

/* ---- Grid ------------------------------------------------------------------------------------ */

.slist {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.sgrid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(300px, 100%), 1fr));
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

.skel__block--badge {
  width: 42px;
  height: 42px;
  border-radius: 13px;
}

.skel__block--title {
  width: 65%;
  height: 12px;
}

.skel__block--sub {
  width: 40%;
  height: 9px;
}

.skel__block--row {
  width: 100%;
  height: 26px;
}

/* ---- Empty, error, no access -------------------------------------------------------------------- */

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
  background: color-mix(in srgb, #7c3aed 13%, transparent);
  color: #6d28d9;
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

/* ---- Motion -------------------------------------------------------------------------------------- */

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
  .sh__medal-inner,
  .sh__plate--front,
  .skel__block {
    animation: none;
  }
}
</style>
