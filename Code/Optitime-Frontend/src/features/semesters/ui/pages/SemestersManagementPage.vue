<template>
  <AppShell :page-title="t('routes.semestersManagement')">
    <div class="mp">
      <!-- Hero -->
      <header class="mh">
        <div class="mh__cover" aria-hidden="true">
          <span class="mh__orb mh__orb--a"></span>
          <span class="mh__orb mh__orb--b"></span>
          <span class="mh__mesh"></span>
        </div>

        <div class="mh__body">
          <!-- A desk calendar, in three dimensions -->
          <div class="mh__cal" aria-hidden="true">
            <div class="mh__cal-inner">
              <span class="mh__page mh__page--back"></span>
              <span class="mh__page mh__page--mid"></span>
              <span class="mh__page mh__page--front">
                <span class="mh__page-band"></span>
                <span class="mh__page-dots">
                  <i v-for="n in 9" :key="n"></i>
                </span>
              </span>
            </div>
          </div>

          <div class="mh__text">
            <h1 class="mh__title">{{ t(`${KEY}.title`) }}</h1>
            <p class="mh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
          </div>

          <div class="mh__actions">
            <AppActionButton
              v-if="can.create.value"
              icon="bi bi-plus-lg"
              variant="primary"
              @click="editor.openCreate()"
            >
              {{ t(`${KEY}.actions.newSemester`) }}
            </AppActionButton>
          </div>
        </div>

        <dl class="mh__stats">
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

      <!-- Nothing is current: every other screen has no term to work in -->
      <div v-if="can.view.value && initialized && !current" class="alarm alarm--hard">
        <i class="bi bi-exclamation-octagon-fill" aria-hidden="true"></i>
        <span class="alarm__text">
          <strong>{{ t(`${KEY}.alarm.noCurrentTitle`) }}</strong>
          <span>{{ t(`${KEY}.alarm.noCurrentText`) }}</span>
        </span>
      </div>

      <!-- Terms covering the same days -->
      <div v-else-if="totals.overlapping > 0" class="alarm">
        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
        <span class="alarm__text">
          <strong>{{ t(`${KEY}.alarm.overlapTitle`, { count: totals.overlapping }) }}</strong>
          <span>{{ t(`${KEY}.alarm.overlapText`) }}</span>
        </span>
      </div>

      <!-- Filters -->
      <div class="mbar">
        <div class="mbar__chips" role="group" :aria-label="t(`${KEY}.filters.label`)">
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

        <label class="mbar__select">
          <span class="visually-hidden">{{ t(`${KEY}.sort.label`) }}</span>
          <i class="bi bi-sort-down" aria-hidden="true"></i>
          <select v-model="sort" :aria-label="t(`${KEY}.sort.label`)">
            <option v-for="option in SORTS" :key="option" :value="option">
              {{ t(`${KEY}.sort.${option}`) }}
            </option>
          </select>
          <i class="bi bi-chevron-down mbar__chev" aria-hidden="true"></i>
        </label>

        <label class="mbar__search">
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
            class="mbar__clear"
            :aria-label="t(`${KEY}.search.clear`)"
            @click="search = ''"
          >
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </label>
      </div>

      <!-- Calendar -->
      <transition name="swap" mode="out-in">
        <section v-if="!can.view.value" key="forbidden" class="mempty">
          <span class="mempty__icon"><i class="bi bi-lock" aria-hidden="true"></i></span>
          <h2 class="mempty__title">{{ t(`${KEY}.empty.forbiddenTitle`) }}</h2>
          <p class="mempty__text">{{ t(`${KEY}.empty.forbiddenText`) }}</p>
        </section>

        <div v-else-if="!initialized && loading" key="loading" class="mgrid" aria-busy="true">
          <div v-for="n in 4" :key="n" class="skel" :style="{ '--i': n }">
            <span class="skel__block skel__block--badge"></span>
            <span class="skel__block skel__block--title"></span>
            <span class="skel__block skel__block--sub"></span>
            <span class="skel__block skel__block--row"></span>
          </div>
        </div>

        <section v-else-if="loadError && !views.length" key="error" class="mempty">
          <span class="mempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
          <h2 class="mempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
          <p class="mempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
          <AppActionButton icon="bi bi-arrow-clockwise" :loading="loading" @click="refresh">
            {{ t(`${KEY}.empty.retry`) }}
          </AppActionButton>
        </section>

        <div v-else-if="visible.length" key="list" class="mlist">
          <ul class="mgrid">
            <SemesterCard
              v-for="(view, index) in pageItems"
              :key="view.id"
              :busy="switching === view.id"
              :can-delete="can.delete.value"
              :can-update="can.update.value"
              :index="index"
              :view="view"
              @delete="requestDelete(view)"
              @make-current="makeCurrent(view)"
              @open="editor.openSemester(view)"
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

        <section v-else key="empty" class="mempty">
          <span class="mempty__icon" :class="{ 'mempty__icon--brand': !filtered }">
            <i :class="filtered ? 'bi bi-search' : 'bi bi-calendar3'" aria-hidden="true"></i>
          </span>
          <h2 class="mempty__title">
            {{ filtered ? t(`${KEY}.empty.searchTitle`) : t(`${KEY}.empty.noneTitle`) }}
          </h2>
          <p class="mempty__text">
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
            {{ t(`${KEY}.actions.newSemester`) }}
          </AppActionButton>
        </section>
      </transition>
    </div>

    <SemesterEditor :editor="editor" />

    <SemesterDeleteDialog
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
import { contentFrom, semesterErrorKey } from '@/features/semesters/lib/semesterErrors'
import { useSemesterEditor } from '@/features/semesters/model/composables/useSemesterEditor'
import { useSemestersManagementPage } from '@/features/semesters/model/composables/useSemestersManagementPage'
import { useSemestersStore } from '@/features/semesters/model/stores/semesters.store'
import SemesterCard from '@/features/semesters/ui/components/SemesterCard.vue'
import SemesterDeleteDialog from '@/features/semesters/ui/components/SemesterDeleteDialog.vue'
import SemesterEditor from '@/features/semesters/ui/components/SemesterEditor.vue'

const KEY = 'pages.semestersManagement'
const STATE_FILTERS = ['all', 'current', 'running', 'upcoming', 'finished']
const SORTS = ['start', 'oldest', 'code', 'name', 'content']
const PAGE_SIZE = 24

const { t } = useI18n()
const toast = useToast()
const store = useSemestersStore()

const {
  initialized,
  loading,
  loadError,
  refresh,
  semesters,
  today,
  views,
  visible,
  current,
  totals,
  search,
  state,
  sort,
  filtered,
  clearFilters,
  can,
} = useSemestersManagementPage()

const editor = useSemesterEditor({ semesters, today, canUpdate: can.update })

const statCells = computed(() => [
  {
    key: 'semesters',
    icon: 'bi bi-calendar3',
    label: t(`${KEY}.stats.semesters`),
    value: totals.value.all,
    note: t(`${KEY}.stats.finishedNote`, { count: totals.value.finished }),
  },
  {
    key: 'current',
    icon: 'bi bi-pin-angle',
    label: t(`${KEY}.stats.daysLeft`),
    value: current.value?.remaining ?? 0,
    note: current.value ? current.value.code : t(`${KEY}.stats.noCurrent`),
    tone: current.value ? '' : 'danger',
  },
  {
    key: 'offerings',
    icon: 'bi bi-journals',
    label: t(`${KEY}.stats.offerings`),
    value: current.value?.offerings ?? 0,
    note: t(`${KEY}.stats.offeringsNote`, { count: totals.value.offerings }),
  },
  {
    key: 'lectures',
    icon: 'bi bi-grid-3x3-gap',
    label: t(`${KEY}.stats.lectures`),
    value: current.value?.lectures ?? 0,
    note: t(`${KEY}.stats.lecturesNote`, { count: totals.value.lectures }),
  },
])

function filterCount(option) {
  return {
    all: totals.value.all,
    current: totals.value.current,
    running: totals.value.running,
    upcoming: totals.value.upcoming,
    finished: totals.value.finished,
  }[option]
}

/* ---- One page of semesters at a time ------------------------------------------------ */

const { page, pageSize, total, from, to, pageItems, setPage, setPageSize, reset } = usePagination(
  () => visible.value,
  { pageSize: PAGE_SIZE, storageKey: 'semesters' },
)

watch([search, state, sort], reset)

/* ---- Making one term the current one -------------------------------------------------- */

const switching = ref('')

async function makeCurrent(view) {
  if (!can.update.value || switching.value) return
  switching.value = view.id
  try {
    const switchedOff = await store.makeCurrent(view.id)
    toast.success(t(`${KEY}.toasts.madeCurrent`, { code: view.code }))
    if (switchedOff > 0) toast.info(t(`${KEY}.toasts.switchedOffOthers`, { count: switchedOff }))
  } catch (error) {
    toast.error(t(semesterErrorKey(error, 'makeCurrent')))
  } finally {
    switching.value = ''
  }
}

/* ---- Delete ---------------------------------------------------------------------------- */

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
    await store.deleteSemester(pendingDelete.value.id)
    toast.success(t(`${KEY}.toasts.deleted`))
    pendingDelete.value = null
  } catch (error) {
    // The server refuses while the term is current or holds anything at all.
    deleteRefusal.value = contentFrom(error)
    deleteError.value = t(semesterErrorKey(error, 'delete'))
  } finally {
    deleting.value = false
  }
}
</script>

<style scoped>
.mp {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: 16px;
}

/* ---- Hero ------------------------------------------------------------------------------- */

.mh {
  position: relative;
  overflow: hidden;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: linear-gradient(135deg, #f0fdfa, #ccfbf1 58%, #99f6e4);
  box-shadow: var(--ot-shadow-sm);
}

.mh__cover {
  position: absolute;
  inset: 0;
  pointer-events: none;
}

.mh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(8px);
}

.mh__orb--a {
  inset-block-start: -110px;
  inset-inline-end: -60px;
  width: 300px;
  height: 300px;
  background: radial-gradient(circle at 35% 35%, rgba(13, 148, 136, 0.26), transparent 70%);
  animation: drift 13s var(--ot-ease-in-out) infinite;
}

.mh__orb--b {
  inset-block-end: -140px;
  inset-inline-start: 12%;
  width: 250px;
  height: 250px;
  background: radial-gradient(circle at 60% 40%, rgba(99, 102, 241, 0.14), transparent 70%);
  animation: drift 17s var(--ot-ease-in-out) infinite reverse;
}

@keyframes drift {
  50% {
    transform: translate3d(-22px, 16px, 0) scale(1.08);
  }
}

.mh__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(color-mix(in srgb, #0f766e 8%, transparent) 1px, transparent 1px),
    linear-gradient(90deg, color-mix(in srgb, #0f766e 8%, transparent) 1px, transparent 1px);
  background-size: 30px 30px;
  mask-image: radial-gradient(circle at 85% 6%, #000, transparent 70%);
}

.mh__body {
  position: relative;
  display: flex;
  align-items: center;
  gap: 20px;
  padding: 22px 26px;
}

/* ---- The desk calendar, in three dimensions ------------------------------------------ */

.mh__cal {
  flex: none;
  width: 96px;
  height: 88px;
  perspective: 680px;
}

.mh__cal-inner {
  position: relative;
  width: 100%;
  height: 100%;
  transform-style: preserve-3d;
  transform: rotateX(18deg) rotateY(-22deg);
  animation: cal-in 900ms var(--ot-ease-out) backwards;
}

@keyframes cal-in {
  from {
    opacity: 0;
    transform: rotateX(18deg) rotateY(-22deg) translateZ(-46px);
  }
}

/* Centred with inset and auto margins, so the stack sits right in both directions. */
.mh__page {
  position: absolute;
  inset: 0;
  margin: auto;
  width: 68px;
  height: 66px;
  border-radius: 12px;
  background: #fff;
  box-shadow: 0 14px 26px rgba(15, 118, 110, 0.26);
}

.mh__page--back {
  transform: translateZ(-20px) rotate(-8deg);
  background: #ccfbf1;
}

.mh__page--mid {
  transform: translateZ(-10px) rotate(-4deg);
  background: #99f6e4;
}

.mh__page--front {
  overflow: hidden;
  transform: translateZ(4px);
  animation: cal-turn 7s var(--ot-ease-in-out) infinite;
}

@keyframes cal-turn {
  50% {
    transform: translateZ(14px) rotate(3deg);
  }
}

.mh__page-band {
  position: absolute;
  inset-block-start: 0;
  inset-inline: 0;
  height: 16px;
  background: linear-gradient(135deg, #2dd4bf, #0f766e);
}

.mh__page-dots {
  position: absolute;
  inset-block-start: 24px;
  inset-inline: 10px;
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 6px;
}

.mh__page-dots i {
  height: 7px;
  border-radius: 2px;
  background: color-mix(in srgb, #0f766e 22%, transparent);
}

.mh__page-dots i:nth-child(5) {
  background: #0d9488;
}

.mh__text {
  flex: 1;
  min-width: 0;
}

.mh__title {
  margin: 0;
  font-size: var(--ot-t-xl);
  font-weight: 900;
  color: #042f2e;
  letter-spacing: -0.01em;
}

.mh__subtitle {
  margin: 5px 0 0;
  max-width: 64ch;
  font-size: var(--ot-t-sm);
  color: #115e59;
  line-height: 1.6;
}

.mh__actions {
  flex: none;
}

/* ---- Stats ------------------------------------------------------------------------------ */

.mh__stats {
  position: relative;
  display: grid;
  grid-template-columns: repeat(4, minmax(0, 1fr));
  gap: 1px;
  margin: 0;
  border-top: 1px solid color-mix(in srgb, #0f766e 14%, transparent);
  background: color-mix(in srgb, #0f766e 14%, transparent);
}

.stat {
  padding: 13px 20px;
  background: color-mix(in srgb, #f0fdfa 78%, transparent);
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
  color: #0f766e;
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
  color: #042f2e;
  font-variant-numeric: tabular-nums;
}

.stat__value--brand {
  color: #0f766e;
}

.stat__value--danger {
  color: #be123c;
}

.stat__value small {
  font-size: 0.64rem;
  font-weight: 700;
  color: #0f766e;
  opacity: 0.85;
}

@media (max-width: 900px) {
  .mh__body {
    flex-wrap: wrap;
  }

  .mh__stats {
    grid-template-columns: repeat(2, minmax(0, 1fr));
  }
}

@media (max-width: 560px) {
  .mh__body {
    padding: 18px;
  }

  .mh__cal {
    display: none;
  }

  .mh__actions {
    width: 100%;
  }

  .stat {
    padding: 11px 14px;
  }
}

/* ---- Alarms -------------------------------------------------------------------------------- */

.alarm {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  padding: 12px 18px;
  border: 1px solid color-mix(in srgb, var(--ot-amber) 32%, transparent);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, var(--ot-amber) 8%, var(--ot-surface));
  color: #92400e;
  text-align: start;
  animation: alarm-in 460ms var(--ot-ease-out) backwards;
}

.alarm--hard {
  border-color: color-mix(in srgb, var(--ot-danger) 30%, transparent);
  background: color-mix(in srgb, var(--ot-danger) 7%, var(--ot-surface));
  color: #be123c;
}

@keyframes alarm-in {
  from {
    opacity: 0;
    transform: translateY(-6px);
  }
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

/* ---- Filter bar ---------------------------------------------------------------------------- */

.mbar {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.mbar__chips {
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
  border-color: color-mix(in srgb, #0d9488 45%, var(--ot-border));
  color: var(--ot-text);
}

.chip.is-on {
  border-color: transparent;
  background: #0f766e;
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

.mbar__select {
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

.mbar__select:focus-within {
  border-color: #0d9488;
  box-shadow: 0 0 0 3px color-mix(in srgb, #0d9488 17%, transparent);
}

.mbar__select > i:first-of-type {
  position: absolute;
  inset-inline-start: 12px;
  color: var(--ot-text-faint);
  font-size: 12px;
  pointer-events: none;
}

.mbar__select select {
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

.mbar__select select:focus {
  outline: none;
}

.mbar__chev {
  position: absolute;
  inset-inline-end: 11px;
  color: var(--ot-text-faint);
  font-size: 10px;
  pointer-events: none;
}

.mbar__search {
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

.mbar__search:focus-within {
  border-color: #0d9488;
  box-shadow: 0 0 0 3px color-mix(in srgb, #0d9488 17%, transparent);
}

.mbar__search > i {
  position: absolute;
  inset-inline-start: 13px;
  color: var(--ot-text-faint);
  font-size: 12px;
  pointer-events: none;
}

.mbar__search input {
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

.mbar__search input:focus {
  outline: none;
}

.mbar__search input::-webkit-search-cancel-button {
  display: none;
}

.mbar__clear {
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

.mbar__clear:hover {
  background: var(--ot-border);
  color: var(--ot-text);
}

/* ---- Grid ------------------------------------------------------------------------------------ */

.mlist {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
}

.mgrid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(330px, 100%), 1fr));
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
  width: 44px;
  height: 44px;
  border-radius: 12px;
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

.mempty {
  display: grid;
  justify-items: center;
  gap: 9px;
  padding: 54px 24px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  text-align: center;
}

.mempty__icon {
  display: grid;
  place-items: center;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 21px;
}

.mempty__icon--brand {
  background: color-mix(in srgb, #0d9488 13%, transparent);
  color: #0f766e;
}

.mempty__title {
  margin: 4px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.mempty__text {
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
  .mh__orb,
  .mh__cal-inner,
  .mh__page--front,
  .skel__block {
    animation: none;
  }
}
</style>
