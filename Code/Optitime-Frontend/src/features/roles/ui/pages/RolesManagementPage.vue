<template>
  <AppShell :page-title="t('routes.rolesManagement')">
    <div class="rp">
      <!-- Hero -->
      <header class="rh">
        <div class="rh__cover" aria-hidden="true">
          <span class="rh__orb rh__orb--a"></span>
          <span class="rh__orb rh__orb--b"></span>
          <span class="rh__orb rh__orb--c"></span>
          <span class="rh__mesh"></span>
        </div>

        <div class="rh__body">
          <!-- Layers of access, stacked in 3D. -->
          <div class="rh__stack" aria-hidden="true">
            <div class="rh__stack-inner">
              <span class="rh__layer rh__layer--3"></span>
              <span class="rh__layer rh__layer--2"></span>
              <span class="rh__layer rh__layer--1">
                <i class="bi bi-shield-lock-fill rh__shield"></i>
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
              {{ t(`${KEY}.actions.newRole`) }}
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
            <dd class="stat__value" :class="{ 'stat__value--brand': index === 0 }">
              <AppCountUp :delay="index * 80" :value="stat.value" />
            </dd>
          </div>
        </dl>
      </header>

      <!-- View switch and search -->
      <div class="rbar">
        <div ref="tabsEl" class="rbar__tabs" role="tablist" :aria-label="t(`${KEY}.views.label`)">
          <span
            class="rbar__ink"
            :class="{ 'is-ready': ink.ready }"
            :style="{ '--x': `${ink.x}px`, '--w': `${ink.w}px` }"
            aria-hidden="true"
          ></span>
          <button
            v-for="option in VIEW_MODES"
            :key="option.key"
            type="button"
            role="tab"
            class="rbar__tab"
            :class="{ 'is-active': mode === option.key }"
            :data-view="option.key"
            :aria-selected="mode === option.key ? 'true' : 'false'"
            @click="mode = option.key"
          >
            <i :class="option.icon" aria-hidden="true"></i>
            {{ t(`${KEY}.views.${option.key}`) }}
            <span v-if="option.key === 'cards'" class="rbar__count">{{ views.length }}</span>
          </button>
        </div>

        <label class="rbar__search">
          <i class="bi bi-search" aria-hidden="true"></i>
          <input
            v-model="search"
            type="search"
            spellcheck="false"
            :placeholder="
              mode === 'cards' ? t(`${KEY}.search.roles`) : t(`${KEY}.search.capabilities`)
            "
            :aria-label="
              mode === 'cards' ? t(`${KEY}.search.roles`) : t(`${KEY}.search.capabilities`)
            "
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

      <!-- Content -->
      <transition name="swap" mode="out-in">
        <div v-if="!initialized && loading" key="loading" class="rgrid" aria-busy="true">
          <div v-for="n in 6" :key="n" class="skel" :style="{ '--i': n }">
            <div class="skel__head">
              <span class="skel__block skel__block--emblem"></span>
              <span class="skel__lines">
                <span class="skel__block skel__block--title"></span>
                <span class="skel__block skel__block--sub"></span>
              </span>
            </div>
            <span class="skel__block skel__block--text"></span>
            <span class="skel__block skel__block--text skel__block--short"></span>
            <div class="skel__access">
              <span class="skel__block skel__block--ring"></span>
              <span class="skel__block skel__block--bars"></span>
            </div>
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

        <div v-else-if="mode === 'cards'" key="cards">
          <TransitionGroup v-if="filteredViews.length" class="rgrid" name="card" tag="div">
            <RoleCard
              v-for="(view, index) in filteredViews"
              :key="view.id"
              :can-delete="can.delete.value"
              :can-duplicate="can.create.value"
              :index="index"
              :view="view"
              @delete="requestDelete(view)"
              @duplicate="editor.openDuplicate(view.role)"
              @open="editor.openRole(view.role)"
            />
            <button
              v-if="can.create.value && !query"
              key="create-tile"
              type="button"
              class="rcreate"
              :style="{ '--i': Math.min(filteredViews.length, 10) }"
              @click="editor.openCreate()"
            >
              <span class="rcreate__plus"><i class="bi bi-plus-lg" aria-hidden="true"></i></span>
              <span class="rcreate__title">{{ t(`${KEY}.create.title`) }}</span>
              <span class="rcreate__text">{{ t(`${KEY}.create.text`) }}</span>
            </button>
          </TransitionGroup>

          <section v-else class="rempty">
            <span class="rempty__icon"><i class="bi bi-search" aria-hidden="true"></i></span>
            <h2 class="rempty__title">{{ t(`${KEY}.empty.searchTitle`) }}</h2>
            <p class="rempty__text">{{ t(`${KEY}.empty.searchText`) }}</p>
            <AppActionButton icon="bi bi-x-lg" @click="search = ''">{{
              t(`${KEY}.search.clear`)
            }}</AppActionButton>
          </section>
        </div>

        <RoleMatrix
          v-else
          key="matrix"
          :catalog="catalog"
          :query="search"
          :views="views"
          @open="(view) => editor.openRole(view.role)"
        />
      </transition>
    </div>

    <RoleEditor :catalog="catalog" :editor="editor" :presets="views" />

    <RoleDeleteDialog
      :busy="deleting"
      :error="deleteError"
      :view="pendingDelete"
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
import { roleErrorKey } from '@/features/roles/lib/roleErrors'
import { useRoleEditor } from '@/features/roles/model/composables/useRoleEditor'
import { useRolesManagementPage } from '@/features/roles/model/composables/useRolesManagementPage'
import RoleCard from '@/features/roles/ui/components/RoleCard.vue'
import RoleDeleteDialog from '@/features/roles/ui/components/RoleDeleteDialog.vue'
import RoleEditor from '@/features/roles/ui/components/RoleEditor.vue'
import RoleMatrix from '@/features/roles/ui/components/RoleMatrix.vue'

const KEY = 'pages.rolesManagement'
const VIEW_STORAGE_KEY = 'optitime.roles.view'
const VIEW_MODES = [
  { key: 'cards', icon: 'bi bi-grid-3x2-gap' },
  { key: 'matrix', icon: 'bi bi-table' },
]

const { t, locale } = useI18n()
const toast = useToast()

const {
  initialized,
  loading,
  loadError,
  refresh,
  deleteRole,
  catalog,
  views,
  filteredViews,
  search,
  query,
  stats,
  can,
} = useRolesManagementPage()

const editor = useRoleEditor({ catalog, canUpdate: can.update })

const statCells = computed(() => [
  {
    key: 'roles',
    icon: 'bi bi-person-badge',
    label: t(`${KEY}.stats.roles`),
    value: stats.value.roles,
  },
  {
    key: 'custom',
    icon: 'bi bi-stars',
    label: t(`${KEY}.stats.custom`),
    value: stats.value.custom,
  },
  {
    key: 'members',
    icon: 'bi bi-people',
    label: t(`${KEY}.stats.members`),
    value: stats.value.members,
  },
  {
    key: 'permissions',
    icon: 'bi bi-key',
    label: t(`${KEY}.stats.permissions`),
    value: stats.value.permissions,
  },
])

/* ---- View mode (remembered per browser) ------------------------------------------ */

function readStoredMode() {
  try {
    return window.localStorage.getItem(VIEW_STORAGE_KEY) === 'matrix' ? 'matrix' : 'cards'
  } catch {
    return 'cards'
  }
}

const mode = ref(readStoredMode())

watch(mode, (value) => {
  // Each view searches different things, so a search does not carry over.
  search.value = ''
  try {
    window.localStorage.setItem(VIEW_STORAGE_KEY, value)
  } catch {
    // Storage can be unavailable; the choice then lasts for this visit only.
  }
})

// The ink slides under the active tab; the tabs differ in width, so it is measured.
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

watch([mode, locale, () => views.value.length], () => nextTick(measureInk))

onMounted(() => {
  nextTick(measureInk)
  if (typeof ResizeObserver !== 'undefined' && tabsEl.value) {
    tabsResize = new ResizeObserver(measureInk)
    tabsResize.observe(tabsEl.value)
  }
})

onBeforeUnmount(() => tabsResize?.disconnect())

/* ---- Delete ---------------------------------------------------------------------- */

const pendingDelete = ref(null)
const deleting = ref(false)
const deleteError = ref('')

function requestDelete(view) {
  deleteError.value = ''
  pendingDelete.value = view
}

async function confirmDelete() {
  const view = pendingDelete.value
  if (!view || deleting.value) return
  deleting.value = true
  deleteError.value = ''
  try {
    await deleteRole(view.id)
    toast.success(t(`${KEY}.toasts.deleted`, { role: view.name }))
    pendingDelete.value = null
  } catch (error) {
    deleteError.value = t(roleErrorKey(error, 'delete'))
    // Someone may have been given this role meanwhile: reload, and let the
    // dialog explain with the current member count.
    if (error?.status === 422 && (await refresh())) {
      const fresh = views.value.find((item) => item.id === view.id)
      if (fresh && pendingDelete.value?.id === view.id) {
        pendingDelete.value = fresh
        if (fresh.deleteBlock) deleteError.value = ''
      }
    }
  } finally {
    deleting.value = false
  }
}
</script>

<style scoped>
.rp {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(14px, 1.6vw, 20px);
  max-width: 1220px;
  margin-inline: auto;
  padding-bottom: 72px;
}

/* ---- Hero ------------------------------------------------------------------------ */

.rh {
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

.rh__cover {
  position: relative;
  height: 116px;
  overflow: hidden;
  background: linear-gradient(
    118deg,
    #1e1b6b 0%,
    #3b2fc4 30%,
    var(--ot-brand-500) 55%,
    #7c3aed 78%,
    #0891b2 100%
  );
}

.rh__cover::after {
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

.rh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(42px);
  mix-blend-mode: screen;
  opacity: 0.75;
}

.rh__orb--a {
  width: 300px;
  height: 300px;
  top: -170px;
  inset-inline-start: 8%;
  background: radial-gradient(circle, #67e8f9 0%, transparent 66%);
  animation: orb-a 16s var(--ot-ease) infinite alternate;
}

.rh__orb--b {
  width: 320px;
  height: 320px;
  top: -180px;
  inset-inline-end: 6%;
  background: radial-gradient(circle, #c4b5fd 0%, transparent 66%);
  animation: orb-b 19s var(--ot-ease) infinite alternate;
}

.rh__orb--c {
  width: 240px;
  height: 240px;
  bottom: -160px;
  inset-inline-start: 46%;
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

/* A faint lattice: permissions as a grid. */
.rh__mesh {
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgba(255, 255, 255, 0.12) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255, 255, 255, 0.12) 1px, transparent 1px);
  background-size: 22px 22px;
  -webkit-mask-image: radial-gradient(120% 90% at 50% 0%, rgba(0, 0, 0, 0.9), transparent 75%);
  mask-image: radial-gradient(120% 90% at 50% 0%, rgba(0, 0, 0, 0.9), transparent 75%);
  animation: mesh 36s linear infinite;
}

@keyframes mesh {
  to {
    background-position:
      0 220px,
      220px 0;
  }
}

.rh__body {
  position: relative;
  display: flex;
  align-items: flex-end;
  gap: 22px;
  padding: 0 28px 20px;
}

/* ---- The 3D stack ------------------------------------------------------------------ */

.rh__stack {
  position: relative;
  flex-shrink: 0;
  width: 108px;
  height: 108px;
  margin-top: -60px;
  perspective: 800px;
  animation: stack-in 1s var(--ot-ease-spring) 180ms backwards;
}

@keyframes stack-in {
  from {
    opacity: 0;
    transform: translateY(22px) scale(0.7);
  }
}

.rh__stack-inner {
  position: absolute;
  inset: 0;
  transform-style: preserve-3d;
  transform: rotateX(56deg) rotateZ(-42deg);
  animation: float 6s var(--ot-ease) infinite alternate;
}

@keyframes float {
  to {
    transform: rotateX(56deg) rotateZ(-42deg) translateZ(8px);
  }
}

.rh__layer {
  position: absolute;
  inset: 14px;
  border-radius: 22px;
  transform-style: preserve-3d;
  animation: spread 6s var(--ot-ease) infinite alternate;
}

.rh__layer--3 {
  --z: 0px;
  --z-open: 0px;
  background: linear-gradient(140deg, #67e8f9, #0891b2);
  box-shadow: 0 30px 40px -10px rgba(8, 145, 178, 0.45);
}

.rh__layer--2 {
  --z: 14px;
  --z-open: 24px;
  background: linear-gradient(140deg, rgba(196, 181, 253, 0.95), rgba(124, 58, 237, 0.92));
}

.rh__layer--1 {
  --z: 28px;
  --z-open: 48px;
  display: grid;
  place-items: center;
  background:
    radial-gradient(120% 90% at 20% 0%, rgba(255, 255, 255, 0.45), transparent 55%),
    linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.4);
}

.rh__layer {
  transform: translateZ(var(--z));
}

@keyframes spread {
  to {
    transform: translateZ(var(--z-open));
  }
}

/* The shield stands up off the top plate, facing the viewer. */
.rh__shield {
  display: block;
  font-size: 34px;
  color: #fff;
  transform: rotateZ(42deg) rotateX(-56deg) translateY(-14px);
  filter: drop-shadow(0 6px 8px rgba(20, 12, 90, 0.45));
}

/* ---- Hero text and stats ------------------------------------------------------------- */

.rh__text {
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

.rh__title {
  margin: 0;
  font-size: clamp(1.3rem, 2.1vw, 1.7rem);
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--ot-text);
}

.rh__subtitle {
  margin: 4px 0 0;
  max-width: 560px;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.rh__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  flex-shrink: 0;
  animation: text-in 700ms var(--ot-ease-out) 420ms backwards;
}

.rh__stats {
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
  margin: 0;
  font-size: 1.5rem;
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--ot-text);
  font-variant-numeric: tabular-nums;
}

.stat__value--brand {
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  -webkit-background-clip: text;
  background-clip: text;
  color: transparent;
}

/* ---- Toolbar (sticky) ------------------------------------------------------------------ */

.rbar {
  position: sticky;
  top: 0;
  z-index: 6;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 12px;
  padding-block: 8px;
  background: color-mix(in srgb, var(--ot-bg) 86%, transparent);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
  animation: text-in 640ms var(--ot-ease-out) 380ms backwards;
}

.rbar__tabs {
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
.rbar__ink {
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

.rbar__ink.is-ready {
  opacity: 1;
}

.rbar__tab {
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

.rbar__tab:hover:not(.is-active) {
  color: var(--ot-text);
}

.rbar__tab.is-active {
  color: #fff;
}

.rbar__tab:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.rbar__count {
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
  transition:
    background var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease);
}

.rbar__tab.is-active .rbar__count {
  background: rgba(255, 255, 255, 0.22);
  color: #fff;
}

.rbar__search {
  display: flex;
  align-items: center;
  flex: 1 1 260px;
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

.rbar__search:focus-within {
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.rbar__search > i {
  width: 42px;
  text-align: center;
  color: var(--ot-text-faint);
}

.rbar__search input {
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

.rbar__search input::-webkit-search-cancel-button {
  display: none;
}

.rbar__clear {
  display: grid;
  place-items: center;
  width: 38px;
  height: 100%;
  border: none;
  background: transparent;
  color: var(--ot-text-faint);
  cursor: pointer;
}

.rbar__clear:hover {
  color: var(--ot-text);
}

/* ---- Card grid: every card the same width and anatomy -------------------------------- */

.rgrid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
  gap: 18px;
}

.card-move,
.card-enter-active,
.card-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-slow) var(--ot-ease-out);
}

.card-enter-from,
.card-leave-to {
  opacity: 0;
  transform: scale(0.96);
}

.card-leave-active {
  position: absolute;
  visibility: hidden;
}

/* "Create a role" sits in the grid as a card of its own. */
.rcreate {
  display: grid;
  place-content: center;
  justify-items: center;
  gap: 8px;
  min-height: 320px;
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

.rcreate:hover {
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

.rcreate:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.rcreate__plus {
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

.rcreate:hover .rcreate__plus {
  transform: rotate(90deg) scale(1.06);
}

.rcreate__title {
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.rcreate__text {
  max-width: 240px;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

/* ---- Empty and error states ------------------------------------------------------------- */

.rempty {
  display: grid;
  justify-items: center;
  gap: 10px;
  padding: 56px 24px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  text-align: center;
}

.rempty__icon {
  display: grid;
  place-items: center;
  width: 60px;
  height: 60px;
  margin-bottom: 4px;
  border-radius: 20px;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 24px;
}

.rempty__title {
  margin: 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  color: var(--ot-text);
}

.rempty__text {
  max-width: 380px;
  margin: 0 0 6px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

/* ---- Skeleton ------------------------------------------------------------------------------ */

.skel {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
  min-height: 320px;
  padding: 20px;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  animation: text-in 500ms var(--ot-ease-out) backwards calc(var(--i) * 60ms);
}

.skel__head,
.skel__access {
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
  width: 52px;
  height: 52px;
  border-radius: 16px;
}

.skel__block--title {
  width: 55%;
  height: 12px;
}

.skel__block--sub {
  width: 35%;
  height: 9px;
}

.skel__block--text {
  height: 9px;
}

.skel__block--short {
  width: 70%;
}

.skel__block--ring {
  width: 58px;
  height: 58px;
  border-radius: 50%;
}

.skel__block--bars {
  flex: 1;
  height: 34px;
  border-radius: 8px;
}

@keyframes shimmer {
  to {
    background-position: -200% 0;
  }
}

/* ---- Swap between views ------------------------------------------------------------------ */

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

/* ---- Responsive ---------------------------------------------------------------------------- */

@media (max-width: 900px) {
  .rh__stats {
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
  .rh__cover {
    height: 100px;
  }

  .rh__body {
    flex-direction: column;
    align-items: center;
    gap: 10px;
    padding: 0 18px 18px;
    text-align: center;
  }

  .rh__text {
    padding-top: 0;
  }

  .rh__subtitle {
    margin-inline: auto;
  }

  .rh__actions {
    justify-content: center;
  }

  .stat {
    padding: 14px 18px;
  }

  .rbar__tabs {
    flex: 1 1 100%;
  }

  .rbar__tab {
    flex: 1;
    justify-content: center;
  }

  .rbar__search {
    max-width: none;
    margin-inline-start: 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .rh__stack-inner,
  .rh__layer,
  .rh__mesh,
  .rh__cover::after,
  .rh__orb {
    animation: none;
  }
}
</style>
