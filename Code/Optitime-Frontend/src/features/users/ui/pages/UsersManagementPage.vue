<template>
  <AppShell :page-title="t('routes.usersManagement')">
    <div class="up">
      <!-- Hero -->
      <header class="uh">
        <div class="uh__cover" aria-hidden="true">
          <span class="uh__orb uh__orb--a"></span>
          <span class="uh__orb uh__orb--b"></span>
          <span class="uh__orb uh__orb--c"></span>
          <span class="uh__mesh"></span>
        </div>

        <div class="uh__body">
          <!-- Accounts as a small stack of cards in 3D -->
          <div class="uh__stack" aria-hidden="true">
            <div class="uh__stack-inner">
              <span class="uh__card uh__card--3"></span>
              <span class="uh__card uh__card--2"></span>
              <span class="uh__card uh__card--1">
                <i class="bi bi-person-fill uh__face"></i>
              </span>
            </div>
          </div>

          <div class="uh__text">
            <h1 class="uh__title">{{ t(`${KEY}.title`) }}</h1>
            <p class="uh__subtitle">{{ t(`${KEY}.subtitle`) }}</p>
          </div>

          <div class="uh__actions">
            <AppActionButton
              v-if="can.create.value"
              icon="bi bi-person-plus"
              variant="primary"
              @click="editor.openCreate()"
            >
              {{ t(`${KEY}.actions.newUser`) }}
            </AppActionButton>
          </div>
        </div>

        <dl class="uh__stats">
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

      <!-- Who to show, and how -->
      <div class="ubar">
        <div ref="tabsEl" class="ubar__tabs" role="tablist" :aria-label="t(`${KEY}.scope.label`)">
          <span
            class="ubar__ink"
            :class="{ 'is-ready': ink.ready }"
            :style="{ '--x': `${ink.x}px`, '--w': `${ink.w}px` }"
            aria-hidden="true"
          ></span>
          <button
            v-for="option in SCOPES"
            :key="option"
            type="button"
            role="tab"
            class="ubar__tab"
            :class="{ 'is-active': scope === option }"
            :data-scope="option"
            :aria-selected="scope === option ? 'true' : 'false'"
            @click="scope = option"
          >
            {{ t(`${KEY}.scope.${option}`) }}
            <span class="ubar__count">{{ scopeCount(option) }}</span>
          </button>
        </div>

        <label class="ubar__search">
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
            class="ubar__clear"
            :aria-label="t(`${KEY}.search.clear`)"
            @click="search = ''"
          >
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </label>
      </div>

      <div class="ufilters">
        <div class="ufilters__chips" role="group" :aria-label="t(`${KEY}.filters.label`)">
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

        <label v-if="roleFilterOptions.length > 1" class="ufilters__select">
          <span class="visually-hidden">{{ t(`${KEY}.filters.role`) }}</span>
          <i class="bi bi-person-badge" aria-hidden="true"></i>
          <select v-model="roleFilter" :aria-label="t(`${KEY}.filters.role`)">
            <option value="">{{ t(`${KEY}.filters.allRoles`) }}</option>
            <option v-for="option in roleFilterOptions" :key="option.code" :value="option.code">
              {{ option.label }} ({{ option.count }})
            </option>
          </select>
          <i class="bi bi-chevron-down ufilters__chev" aria-hidden="true"></i>
        </label>

        <label class="ufilters__select">
          <span class="visually-hidden">{{ t(`${KEY}.sort.label`) }}</span>
          <i class="bi bi-sort-down" aria-hidden="true"></i>
          <select v-model="sort" :aria-label="t(`${KEY}.sort.label`)">
            <option v-for="option in SORTS" :key="option" :value="option">
              {{ t(`${KEY}.sort.${option}`) }}
            </option>
          </select>
          <i class="bi bi-chevron-down ufilters__chev" aria-hidden="true"></i>
        </label>

        <span class="ufilters__count">{{
          t(`${KEY}.filters.showing`, { count: visible.length })
        }}</span>
      </div>

      <!-- Directory -->
      <transition name="swap" mode="out-in">
        <div v-if="!initialized && loading" key="loading" class="udir" aria-busy="true">
          <div v-for="n in 6" :key="n" class="skel" :style="{ '--i': n }">
            <span class="skel__block skel__block--avatar"></span>
            <span class="skel__lines">
              <span class="skel__block skel__block--title"></span>
              <span class="skel__block skel__block--sub"></span>
            </span>
            <span class="skel__block skel__block--chip"></span>
          </div>
        </div>

        <section v-else-if="loadError && !views.length" key="error" class="uempty">
          <span class="uempty__icon"><i class="bi bi-wifi-off" aria-hidden="true"></i></span>
          <h2 class="uempty__title">{{ t(`${KEY}.empty.errorTitle`) }}</h2>
          <p class="uempty__text">{{ t(`${KEY}.empty.errorText`) }}</p>
          <AppActionButton icon="bi bi-arrow-clockwise" :loading="loading" @click="refresh">
            {{ t(`${KEY}.empty.retry`) }}
          </AppActionButton>
        </section>

        <div v-else-if="visible.length" key="list" class="udir">
          <header class="udir__head">
            <span class="udir__head-cell udir__head-cell--person">{{
              t(`${KEY}.table.person`)
            }}</span>
            <span class="udir__head-cell">{{ t(`${KEY}.table.role`) }}</span>
            <span class="udir__head-cell">{{ t(`${KEY}.table.place`) }}</span>
            <span class="udir__head-cell">{{ t(`${KEY}.table.lastSeen`) }}</span>
            <span class="udir__head-cell">{{ t(`${KEY}.table.status`) }}</span>
          </header>

          <ul class="udir__list">
            <UserRow
              v-for="(view, index) in pageItems"
              :key="view.id"
              :can-delete="can.delete.value"
              :index="index"
              :now="now"
              :view="view"
              @delete="requestDelete(view)"
              @open="editor.openUser(view)"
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

          <p v-if="scope === 'instructor' || scope === 'student'" class="udir__note">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            {{ t(`${KEY}.profileNote.${scope}`) }}
            <RouterLink v-if="profileRoute" class="udir__link" :to="profileRoute">
              {{ t(`${KEY}.profileNoteLink.${scope}`) }}
            </RouterLink>
          </p>
        </div>

        <section v-else key="empty" class="uempty">
          <span class="uempty__icon" :class="{ 'uempty__icon--brand': !filtered }">
            <i :class="filtered ? 'bi bi-search' : 'bi bi-people'" aria-hidden="true"></i>
          </span>
          <h2 class="uempty__title">
            {{ filtered ? t(`${KEY}.empty.searchTitle`) : t(`${KEY}.empty.noneTitle`) }}
          </h2>
          <p class="uempty__text">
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
            {{ t(`${KEY}.actions.newUser`) }}
          </AppActionButton>
        </section>
      </transition>
    </div>

    <UserEditor :editor="editor" :faculties="faculties" @changed="refresh" />

    <UserDeleteDialog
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
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink } from 'vue-router'
import { useToast } from 'vue-toastification'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppPagination from '@/components/common/AppPagination.vue'
import AppShell from '@/components/layout/AppShell.vue'
import { teachingLoadFrom, userErrorKey } from '@/features/users/lib/userErrors'
import { useUserEditor } from '@/features/users/model/composables/useUserEditor'
import { useUsersManagementPage } from '@/features/users/model/composables/useUsersManagementPage'
import { useUsersStore } from '@/features/users/model/stores/users.store'
import UserDeleteDialog from '@/features/users/ui/components/UserDeleteDialog.vue'
import UserEditor from '@/features/users/ui/components/UserEditor.vue'
import UserRow from '@/features/users/ui/components/UserRow.vue'
import { usePagination } from '@/lib/usePagination'
import { useAuthStore } from '@/store/auth.store'

const KEY = 'pages.usersManagement'
const SCOPES = ['staff', 'instructor', 'student', 'all']
const STATUS_FILTERS = ['all', 'active', 'inactive', 'suspended', 'locked', 'never']
const SORTS = ['name', 'role', 'lastLogin', 'newest']
const PAGE_SIZE = 25

const { t } = useI18n()
const toast = useToast()
const store = useUsersStore()
const authStore = useAuthStore()

const {
  initialized,
  loading,
  loadError,
  refresh,
  roles,
  assignableRoles,
  faculties,
  views,
  visible,
  totals,
  search,
  scope,
  status,
  roleFilter,
  roleFilterOptions,
  sort,
  filtered,
  clearFilters,
  can,
} = useUsersManagementPage()

const editor = useUserEditor({ assignableRoles, roles, faculties, canUpdate: can.update })

/* ---- Stats and scope counts ---------------------------------------------------- */

const statCells = computed(() => [
  {
    key: 'staff',
    icon: 'bi bi-person-workspace',
    label: t(`${KEY}.stats.staff`),
    value: totals.value.staff,
  },
  {
    key: 'accounts',
    icon: 'bi bi-people',
    label: t(`${KEY}.stats.accounts`),
    value: totals.value.all,
    note: t(`${KEY}.stats.profilesNote`, {
      count: totals.value.instructors + totals.value.students,
    }),
  },
  {
    key: 'active',
    icon: 'bi bi-person-check',
    label: t(`${KEY}.stats.active`),
    value: totals.value.active,
  },
  {
    key: 'never',
    icon: 'bi bi-hourglass',
    label: t(`${KEY}.stats.never`),
    value: totals.value.never,
  },
])

function scopeCount(option) {
  const counts = totals.value
  return {
    staff: counts.staff,
    instructor: counts.instructors,
    student: counts.students,
    all: counts.all,
  }[option]
}

/** Where the profile data of these accounts is managed. */
const profileRoute = computed(() => {
  if (scope.value === 'instructor' && authStore.hasPermission('users.view')) {
    return { name: 'instructors-management' }
  }
  if (scope.value === 'student' && authStore.hasPermission('users.view')) {
    return { name: 'students-management' }
  }
  return null
})

/* ---- One page of accounts at a time ---------------------------------------------- */

const { page, pageSize, total, from, to, pageItems, setPage, setPageSize, reset } = usePagination(
  () => visible.value,
  { pageSize: PAGE_SIZE, storageKey: 'users' },
)

// Any change to the filters starts again from the first page.
watch([scope, status, roleFilter, search, sort], reset)

/* ---- "3 days ago" stays true while the page is open ------------------------------ */

const now = ref(Date.now())
let clock = 0

/* ---- The ink slides under the active scope --------------------------------------- */

const tabsEl = ref(null)
const ink = reactive({ x: 0, w: 0, ready: false })
let tabsResize = null

function measureInk() {
  const tab = tabsEl.value?.querySelector(`[data-scope="${scope.value}"]`)
  if (!tab) return
  ink.x = tab.offsetLeft
  ink.w = tab.offsetWidth
  ink.ready = true
}

watch([scope, () => totals.value.all, () => t(`${KEY}.scope.staff`)], () => nextTick(measureInk))

onMounted(() => {
  nextTick(measureInk)
  if (typeof ResizeObserver !== 'undefined' && tabsEl.value) {
    tabsResize = new ResizeObserver(measureInk)
    tabsResize.observe(tabsEl.value)
  }
  clock = window.setInterval(() => {
    now.value = Date.now()
  }, 60_000)
})

onBeforeUnmount(() => {
  tabsResize?.disconnect()
  window.clearInterval(clock)
})

/* ---- Delete ---------------------------------------------------------------------- */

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
    await store.removeUser(target.id)
    toast.success(t(`${KEY}.toasts.deleted`, { name: target.name }))
    pendingDelete.value = null
  } catch (error) {
    deleteError.value = t(userErrorKey(error, 'delete'))
    const teaching = teachingLoadFrom(error)
    // It may have been given sections meanwhile: reload and explain with the counts.
    if (error?.status === 422 && (await refresh())) {
      const fresh = views.value.find((view) => view.id === target.id)
      if (fresh) {
        pendingDelete.value = fresh
        if (fresh.isSelf || fresh.teaching > 0) deleteError.value = ''
      }
    }
    if (teaching) deleteSessions.value = teaching.sessions
  } finally {
    deleting.value = false
  }
}
</script>

<style scoped>
.up {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(12px, 1.4vw, 18px);
  max-width: 1240px;
  margin-inline: auto;
  padding-bottom: 72px;
}

/* ---- Hero --------------------------------------------------------------------- */

.uh {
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

.uh__cover {
  position: relative;
  height: 116px;
  overflow: hidden;
  background: linear-gradient(
    118deg,
    #0f2a5e 0%,
    #1d4ed8 26%,
    var(--ot-brand-500) 56%,
    #a855f7 82%,
    #f472b6 100%
  );
}

.uh__cover::after {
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

.uh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(42px);
  mix-blend-mode: screen;
  opacity: 0.72;
}

.uh__orb--a {
  width: 300px;
  height: 300px;
  top: -170px;
  inset-inline-start: 10%;
  background: radial-gradient(circle, #67e8f9 0%, transparent 66%);
  animation: orb-a 16s var(--ot-ease) infinite alternate;
}

.uh__orb--b {
  width: 320px;
  height: 320px;
  top: -180px;
  inset-inline-end: 8%;
  background: radial-gradient(circle, #fbcfe8 0%, transparent 66%);
  animation: orb-b 19s var(--ot-ease) infinite alternate;
}

.uh__orb--c {
  width: 230px;
  height: 230px;
  bottom: -150px;
  inset-inline-start: 46%;
  background: radial-gradient(circle, #c4b5fd 0%, transparent 66%);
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

.uh__mesh {
  position: absolute;
  inset: 0;
  background-image: radial-gradient(rgba(255, 255, 255, 0.35) 1px, transparent 1px);
  background-size: 20px 20px;
  -webkit-mask-image: radial-gradient(120% 90% at 50% 0%, rgba(0, 0, 0, 0.85), transparent 75%);
  mask-image: radial-gradient(120% 90% at 50% 0%, rgba(0, 0, 0, 0.85), transparent 75%);
  animation: mesh 34s linear infinite;
}

@keyframes mesh {
  to {
    background-position: 200px 0;
  }
}

.uh__body {
  position: relative;
  display: flex;
  align-items: flex-end;
  gap: 22px;
  padding: 0 28px 20px;
}

/* ---- The 3D stack of account cards ----------------------------------------------- */

.uh__stack {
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

.uh__stack-inner {
  position: absolute;
  inset: 0;
  transform-style: preserve-3d;
  transform: rotateX(52deg) rotateZ(-40deg);
  animation: stack-float 6.5s var(--ot-ease) infinite alternate;
}

@keyframes stack-float {
  to {
    transform: rotateX(52deg) rotateZ(-40deg) translateZ(10px);
  }
}

.uh__card {
  position: absolute;
  inset: 16px;
  border-radius: 16px;
  transform-style: preserve-3d;
  animation: spread 6.5s var(--ot-ease) infinite alternate;
}

.uh__card--3 {
  --z: 0px;
  --z-open: 0px;
  background: linear-gradient(140deg, #f0abfc, #c026d3);
  box-shadow: 0 26px 36px -12px rgba(146, 22, 155, 0.45);
}

.uh__card--2 {
  --z: 14px;
  --z-open: 26px;
  background: linear-gradient(140deg, #a5b4fc, #4f46e5);
}

.uh__card--1 {
  --z: 28px;
  --z-open: 52px;
  display: grid;
  place-items: center;
  background:
    radial-gradient(120% 90% at 20% 0%, rgba(255, 255, 255, 0.45), transparent 55%),
    linear-gradient(140deg, #67e8f9, #0284c7);
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.4);
}

.uh__card {
  transform: translateZ(var(--z));
}

@keyframes spread {
  to {
    transform: translateZ(var(--z-open));
  }
}

/* The face stands up off the top card, looking at the viewer. */
.uh__face {
  display: block;
  font-size: 30px;
  color: #fff;
  transform: rotateZ(40deg) rotateX(-52deg) translateY(-12px);
  filter: drop-shadow(0 6px 8px rgba(12, 28, 90, 0.45));
}

/* ---- Hero text and stats ----------------------------------------------------------- */

.uh__text {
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

.uh__title {
  margin: 0;
  font-size: clamp(1.3rem, 2.1vw, 1.7rem);
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--ot-text);
}

.uh__subtitle {
  margin: 4px 0 0;
  max-width: 600px;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.uh__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  flex-shrink: 0;
  animation: text-in 700ms var(--ot-ease-out) 420ms backwards;
}

.uh__stats {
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

/* ---- Scope bar (sticky) ------------------------------------------------------------- */

.ubar {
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

.ubar__tabs {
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
.ubar__ink {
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

.ubar__ink.is-ready {
  opacity: 1;
}

.ubar__tab {
  position: relative;
  z-index: 1;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  height: 36px;
  padding: 0 14px;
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

.ubar__tab:hover:not(.is-active) {
  color: var(--ot-text);
}

.ubar__tab.is-active {
  color: #fff;
}

.ubar__tab:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.ubar__count {
  display: grid;
  place-items: center;
  min-width: 22px;
  height: 20px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 0.68rem;
  font-weight: 800;
  font-variant-numeric: tabular-nums;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease);
}

.ubar__tab.is-active .ubar__count {
  background: rgba(255, 255, 255, 0.22);
  color: #fff;
}

.ubar__search {
  display: flex;
  align-items: center;
  flex: 1 1 240px;
  max-width: 420px;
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

.ubar__search:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.ubar__search > i {
  width: 42px;
  text-align: center;
  color: var(--ot-text-faint);
}

.ubar__search input {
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

.ubar__search input::-webkit-search-cancel-button {
  display: none;
}

.ubar__clear {
  display: grid;
  place-items: center;
  width: 38px;
  height: 100%;
  border: none;
  background: transparent;
  color: var(--ot-text-faint);
  cursor: pointer;
}

.ubar__clear:hover {
  color: var(--ot-text);
}

/* ---- Filters ------------------------------------------------------------------------- */

.ufilters {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 12px;
}

.ufilters__chips {
  display: flex;
  gap: 4px;
  padding: 4px;
  border-radius: 12px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
}

.chip {
  height: 30px;
  padding: 0 12px;
  border: none;
  border-radius: 8px;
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

.ufilters__select {
  position: relative;
  display: flex;
  align-items: center;
  height: 38px;
  border-radius: 12px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
}

.ufilters__select:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.ufilters__select > i:first-of-type {
  position: absolute;
  inset-inline-start: 12px;
  font-size: 13px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.ufilters__select select {
  height: 100%;
  padding-inline: 34px 30px;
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

.ufilters__chev {
  position: absolute;
  inset-inline-end: 11px;
  font-size: 10px;
  color: var(--ot-text-faint);
  pointer-events: none;
}

.ufilters__count {
  margin-inline-start: auto;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-faint);
}

/* ---- Directory --------------------------------------------------------------------- */

.udir {
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
  animation: text-in 560ms var(--ot-ease-out) backwards;
}

.udir__head {
  display: grid;
  grid-template-columns:
    44px minmax(180px, 2fr) minmax(120px, 1fr) minmax(120px, 1.2fr) minmax(100px, 0.9fr)
    auto;
  gap: 14px;
  padding: 12px 22px;
  background: var(--ot-surface-2);
  border-bottom: 1px solid var(--ot-border-soft);
}

.udir__head-cell {
  font-size: 0.62rem;
  font-weight: 800;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.udir__head-cell--person {
  grid-column: 1 / 3;
}

.udir__list {
  margin: 0;
  padding: 0;
  list-style: none;
}

.udir__note {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 0;
  padding: 12px 22px;
  border-top: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.udir__link {
  color: var(--ot-brand-700);
  font-weight: 800;
  text-decoration: none;
}

.udir__link:hover {
  text-decoration: underline;
}

@media (max-width: 1080px) {
  .udir__head {
    display: none;
  }
}

/* ---- Empty, error and skeleton ------------------------------------------------------- */

.uempty {
  display: grid;
  justify-items: center;
  gap: 10px;
  padding: 56px 24px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  text-align: center;
}

.uempty__icon {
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

.uempty__icon--brand {
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  color: #fff;
  box-shadow: var(--ot-shadow-glow-soft);
}

.uempty__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.uempty__text {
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
  width: 40%;
  height: 11px;
}

.skel__block--sub {
  width: 25%;
  height: 9px;
}

.skel__block--chip {
  width: 96px;
  height: 26px;
  border-radius: var(--ot-r-pill);
}

@keyframes shimmer {
  to {
    background-position: -200% 0;
  }
}

/* ---- Swap ----------------------------------------------------------------------------- */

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

/* ---- Responsive ------------------------------------------------------------------------- */

@media (max-width: 900px) {
  .uh__stats {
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
  .uh__cover {
    height: 100px;
  }

  .uh__body {
    flex-direction: column;
    align-items: center;
    gap: 10px;
    padding: 0 18px 18px;
    text-align: center;
  }

  .uh__text {
    padding-top: 0;
  }

  .uh__subtitle {
    margin-inline: auto;
  }

  .uh__actions {
    justify-content: center;
  }

  .stat {
    padding: 14px 18px;
  }

  .ubar__tabs {
    flex: 1 1 100%;
    overflow-x: auto;
    scrollbar-width: none;
  }

  .ubar__search {
    max-width: none;
    margin-inline-start: 0;
  }

  .ufilters__count {
    width: 100%;
    margin-inline-start: 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .uh__stack-inner,
  .uh__card,
  .uh__mesh,
  .uh__cover::after,
  .uh__orb {
    animation: none;
  }
}
</style>
