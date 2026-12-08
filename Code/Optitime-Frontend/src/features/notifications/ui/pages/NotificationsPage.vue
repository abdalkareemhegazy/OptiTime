<template>
  <AppShell :page-title="t('routes.notifications')">
    <div ref="rootEl" class="np">
      <!-- Hero -->
      <header class="nh">
        <div class="nh__cover" aria-hidden="true">
          <span class="nh__orb nh__orb--a"></span>
          <span class="nh__orb nh__orb--b"></span>
          <span class="nh__orb nh__orb--c"></span>
          <span class="nh__mesh"></span>
        </div>

        <div class="nh__body">
          <div class="nh__bell" :class="{ 'has-unread': unreadCount > 0 }">
            <span class="nh__ripple" aria-hidden="true"></span>
            <span class="nh__ripple nh__ripple--late" aria-hidden="true"></span>
            <i
              class="bi bi-bell-fill nh__bell-icon"
              :class="{ 'is-ringing': ringing }"
              aria-hidden="true"
              @animationend="ringing = false"
            ></i>
            <transition name="pop">
              <span v-if="unreadCount" class="nh__badge">
                <AppCountUp :duration="700" :value="unreadCount" />
              </span>
            </transition>
          </div>

          <div class="nh__text">
            <h1 class="nh__title">{{ t('pages.notifications.title') }}</h1>
            <p class="nh__subtitle">{{ t('pages.notifications.subtitle') }}</p>
          </div>

          <div class="nh__actions">
            <AppActionButton v-if="canOpenSettings" icon="bi bi-sliders2" @click="openPreferences">
              {{ t('pages.notifications.actions.preferences') }}
            </AppActionButton>
            <AppActionButton
              v-if="canUpdate"
              :disabled="!unreadCount"
              icon="bi bi-check2-all"
              :loading="markingAll"
              variant="primary"
              @click="handleMarkAll"
            >
              {{ t('pages.notifications.actions.markAllAsRead') }}
            </AppActionButton>
          </div>
        </div>

        <dl class="nh__stats">
          <div class="stat" style="--s: 0">
            <dt class="stat__label">{{ t('pages.notifications.stats.unread') }}</dt>
            <dd class="stat__value stat__value--brand"><AppCountUp :value="unreadCount" /></dd>
          </div>
          <div class="stat" style="--s: 1">
            <dt class="stat__label">{{ t('pages.notifications.stats.today') }}</dt>
            <dd class="stat__value"><AppCountUp :delay="80" :value="todayCount" /></dd>
          </div>
          <div class="stat" style="--s: 2">
            <dt class="stat__label">{{ t('pages.notifications.stats.total') }}</dt>
            <dd class="stat__value"><AppCountUp :delay="160" :value="notificationsCount" /></dd>
          </div>
          <div class="stat stat--alerts" style="--s: 3">
            <dt class="stat__label">{{ t('pages.notifications.alerts.title') }}</dt>
            <dd class="stat__alert">
              <span class="alert-state" :class="`is-${alertState}`">
                <span class="alert-state__dot" aria-hidden="true"></span>
                {{ alertLabel }}
              </span>
              <button
                v-if="alertState === 'off'"
                type="button"
                class="alert-enable"
                :disabled="enablingAlerts"
                @click="enableAlerts"
              >
                {{ t('pages.notifications.actions.enableAlerts') }}
              </button>
            </dd>
          </div>
        </dl>
      </header>

      <!-- Filters -->
      <div class="fbar">
        <div
          ref="filterListEl"
          class="fbar__list"
          role="tablist"
          :aria-label="t('pages.notifications.filters.label')"
        >
          <span
            class="fbar__indicator"
            :class="{ 'is-ready': indicator.ready }"
            :style="{ '--x': `${indicator.x}px`, '--w': `${indicator.w}px` }"
            aria-hidden="true"
          ></span>
          <button
            v-for="key in FILTERS"
            :key="key"
            type="button"
            role="tab"
            class="fbar__tab"
            :class="{ 'is-active': filter === key }"
            :data-filter="key"
            :aria-selected="filter === key ? 'true' : 'false'"
            @click="filter = key"
          >
            {{ t(`pages.notifications.filters.${key}`) }}
            <span v-if="filterCounts[key] !== undefined" class="fbar__count">{{
              formatCount(filterCounts[key])
            }}</span>
          </button>
        </div>

        <span class="fbar__live" :title="t('pages.notifications.hero.liveHint')">
          <span class="fbar__live-dot" aria-hidden="true"></span>
          {{ t('pages.notifications.hero.live') }}
        </span>
      </div>

      <!-- Content -->
      <transition name="swap" mode="out-in">
        <!-- First load -->
        <section v-if="!initialized && loading" key="loading" class="group" aria-busy="true">
          <div v-for="n in 4" :key="n" class="skeleton" :style="{ '--i': n }">
            <span class="skeleton__icon"></span>
            <span class="skeleton__lines">
              <span class="skeleton__line skeleton__line--short"></span>
              <span class="skeleton__line"></span>
              <span class="skeleton__line skeleton__line--mid"></span>
            </span>
          </div>
        </section>

        <!-- Failed to load -->
        <section v-else-if="loadError && !entries.length" key="error" class="group">
          <NotificationsEmpty
            icon="bi bi-wifi-off"
            :text="t('pages.notifications.errors.loadHint')"
            :title="t('pages.notifications.errors.load')"
          >
            <AppActionButton class="empty-action" icon="bi bi-arrow-clockwise" @click="refresh">
              {{ t('pages.notifications.actions.retry') }}
            </AppActionButton>
          </NotificationsEmpty>
        </section>

        <!-- Nothing to show for this filter -->
        <section v-else-if="!groups.length" :key="`empty-${filter}`" class="group">
          <NotificationsEmpty
            :icon="emptyState.icon"
            :text="emptyState.text"
            :title="emptyState.title"
          />
        </section>

        <!-- Grouped by day -->
        <div v-else :key="`list-${filter}`" class="groups">
          <TransitionGroup name="group">
            <section v-for="group in groups" :key="group.key" class="group">
              <header class="group__head">
                <h2 class="group__title">{{ t(`pages.notifications.groups.${group.key}`) }}</h2>
                <span class="group__count">{{ formatCount(group.entries.length) }}</span>
              </header>
              <TransitionGroup
                class="group__list"
                name="row"
                tag="ul"
                @before-leave="lockRowHeight"
              >
                <NotificationItem
                  v-for="entry in group.entries"
                  :key="entry.notification.id"
                  :can-update="canUpdate"
                  :fresh="freshIds.has(entry.notification.id)"
                  :index="entry.order"
                  :notification="entry.notification"
                  :now="now"
                  :view="entry.view"
                  @delete="deleteItem(entry.notification)"
                  @open="openItem(entry)"
                  @read="readItem(entry.notification)"
                />
              </TransitionGroup>
            </section>
          </TransitionGroup>
        </div>
      </transition>

      <!-- Older pages load as the end of the list comes into view -->
      <div v-if="initialized && hasMore" ref="sentinelEl" class="more">
        <AppActionButton icon="bi bi-clock-history" :loading="loadingMore" @click="loadUntilFilled">
          {{ t('pages.notifications.actions.loadMore') }}
        </AppActionButton>
      </div>

      <!-- Undo for the last deletion -->
      <transition name="snack">
        <div v-if="pendingUndo" :key="pendingUndo.key" class="snack" role="status">
          <i class="bi bi-trash3 snack__icon" aria-hidden="true"></i>
          <span class="snack__text">{{ t('pages.notifications.toasts.deleted') }}</span>
          <button type="button" class="snack__undo" @click="undoDelete">
            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
            {{ t('pages.notifications.actions.undo') }}
          </button>
          <span
            class="snack__timer"
            :style="{ '--undo-ms': `${UNDO_MS}ms` }"
            aria-hidden="true"
          ></span>
        </div>
      </transition>
    </div>
  </AppShell>
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import AppActionButton from '@/components/common/AppActionButton.vue'
import AppCountUp from '@/components/common/AppCountUp.vue'
import AppShell from '@/components/layout/AppShell.vue'
import { isPushAvailable } from '@/features/notifications/lib/firebase.messaging'
import { dayGroup } from '@/features/notifications/lib/notificationTime'
import { useNotificationsPage } from '@/features/notifications/model/composables/useNotificationsPage'
import { setupNotificationsRealtime } from '@/features/notifications/model/composables/useNotificationsRealtime'
import NotificationItem from '@/features/notifications/ui/components/NotificationItem.vue'
import NotificationsEmpty from '@/features/notifications/ui/components/NotificationsEmpty.vue'

const { t, locale } = useI18n()
const router = useRouter()
const toast = useToast()

const {
  entries,
  initialized,
  loading,
  loadError,
  loadingMore,
  hasMore,
  notificationsCount,
  unreadCount,
  todayCount,
  canUpdate,
  canOpenSettings,
  refresh,
  loadMore,
  markAsRead,
  markAllAsRead,
  removeLocally,
  restoreLocally,
  commitDelete,
} = useNotificationsPage()

const rootEl = ref(null)

function formatCount(value) {
  return new Intl.NumberFormat(locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-US').format(value)
}

// Relative times ("5 minutes ago") are refreshed by this clock.
const now = ref(Date.now())
let clockTimer = 0

/* ---- Filters -------------------------------------------------------------- */

const FILTERS = ['all', 'unread', 'schedule', 'requests', 'grades', 'announcements', 'account']
const filter = ref('all')

// Only these two are known across every page, so only they show a count.
const filterCounts = computed(() => ({ all: notificationsCount.value, unread: unreadCount.value }))

const visible = computed(() =>
  entries.value.filter(({ notification, view }) => {
    if (filter.value === 'all') return true
    if (filter.value === 'unread') return !notification.is_read
    return view.category === filter.value
  }),
)

const GROUP_ORDER = ['today', 'yesterday', 'week', 'older']

const groups = computed(() => {
  const buckets = new Map(GROUP_ORDER.map((key) => [key, []]))
  let order = 0
  for (const entry of visible.value) {
    // The order drives the entrance cascade; capped so long lists don't lag.
    buckets
      .get(dayGroup(entry.notification.created_at, now.value))
      .push({ ...entry, order: Math.min(order, 12) })
    order += 1
  }
  return GROUP_ORDER.filter((key) => buckets.get(key).length).map((key) => ({
    key,
    entries: buckets.get(key),
  }))
})

const emptyState = computed(() => {
  const base = 'pages.notifications.emptyStates'
  if (filter.value === 'all') {
    return { icon: 'bi bi-bell', title: t(`${base}.allTitle`), text: t(`${base}.allText`) }
  }
  if (filter.value === 'unread') {
    return {
      icon: 'bi bi-check2-all',
      title: t(`${base}.unreadTitle`),
      text: t(`${base}.unreadText`),
    }
  }
  return { icon: 'bi bi-funnel', title: t(`${base}.filterTitle`), text: t(`${base}.filterText`) }
})

// The indicator slides under the active tab; tabs differ in width, so it is measured.
const filterListEl = ref(null)
const indicator = reactive({ x: 0, w: 0, ready: false })
let filterResize = null

function measureFilter() {
  const tab = filterListEl.value?.querySelector(`[data-filter="${filter.value}"]`)
  if (!tab) return
  indicator.x = tab.offsetLeft
  indicator.w = tab.offsetWidth
  indicator.ready = true
}

watch([filter, locale, () => filterCounts.value.all, () => filterCounts.value.unread], () =>
  nextTick(measureFilter),
)

watch(filter, () => {
  nextTick(() => {
    const list = filterListEl.value
    if (!list || list.scrollWidth <= list.clientWidth) return
    list
      .querySelector(`[data-filter="${filter.value}"]`)
      ?.scrollIntoView({ block: 'nearest', inline: 'nearest' })
  })
})

/* ---- Bell and fresh arrivals ------------------------------------------------ */

const ringing = ref(false)
const freshIds = reactive(new Set())
let newestSeen = null

function ring() {
  ringing.value = false
  requestAnimationFrame(() => {
    ringing.value = true
  })
}

function timeOf(item) {
  return new Date(item.created_at).getTime() || 0
}

function newestOf(items) {
  return items.reduce((newest, item) => Math.max(newest, timeOf(item)), 0)
}

// The baseline is whatever was loaded first (possibly nothing).
watch(
  initialized,
  (ready) => {
    if (ready && newestSeen === null)
      newestSeen = newestOf(entries.value.map(({ notification }) => notification))
  },
  { immediate: true },
)

// Anything newer than the baseline arrived live: highlight it and ring.
// Older rows from "load more" or an undo are never treated as new.
watch(
  () => entries.value.map(({ notification }) => notification),
  (items) => {
    if (newestSeen === null) return
    let arrived = false
    for (const item of items) {
      if (timeOf(item) > newestSeen && !freshIds.has(item.id)) {
        freshIds.add(item.id)
        window.setTimeout(() => freshIds.delete(item.id), 3600)
        arrived = true
      }
    }
    newestSeen = Math.max(newestSeen, newestOf(items))
    if (arrived) ring()
  },
)

// Lets a deleted row fold from its real height rather than a fixed maximum.
function lockRowHeight(el) {
  el.style.setProperty('--row-h', `${el.offsetHeight}px`)
}

/* ---- Actions ------------------------------------------------------------------ */

const markingAll = ref(false)

async function handleMarkAll() {
  if (!unreadCount.value || markingAll.value) return
  markingAll.value = true
  const ok = await markAllAsRead()
  markingAll.value = false
  if (ok) toast.success(t('pages.notifications.toasts.allRead'))
  else toast.error(t('pages.notifications.errors.action'))
}

function openItem({ notification, view }) {
  if (!notification.is_read && canUpdate.value) {
    markAsRead(notification.id).then(
      (ok) => ok || toast.error(t('pages.notifications.errors.action')),
    )
  }
  if (view.route) router.push(view.route).catch(() => {})
}

async function readItem(notification) {
  if (!(await markAsRead(notification.id))) toast.error(t('pages.notifications.errors.action'))
}

function openPreferences() {
  router.push({ name: 'user-settings', hash: '#notifications' })
}

/* ---- Delete with undo --------------------------------------------------------- */

const UNDO_MS = 5000
const pendingUndo = ref(null)

function deleteItem(notification) {
  // Only one deletion waits at a time; an earlier one is committed now.
  flushUndo()
  const item = removeLocally(notification.id)
  if (!item) return
  pendingUndo.value = {
    item,
    key: `${item.id}-${Date.now()}`,
    timer: window.setTimeout(finalizeDelete, UNDO_MS),
  }
}

async function finalizeDelete() {
  const pending = pendingUndo.value
  if (!pending) return
  pendingUndo.value = null
  window.clearTimeout(pending.timer)
  if (!(await commitDelete(pending.item))) toast.error(t('pages.notifications.errors.action'))
}

function flushUndo() {
  if (pendingUndo.value) finalizeDelete()
}

function undoDelete() {
  const pending = pendingUndo.value
  if (!pending) return
  window.clearTimeout(pending.timer)
  pendingUndo.value = null
  restoreLocally(pending.item)
}

/* ---- Desktop alerts ------------------------------------------------------------ */

const alertState = ref('checking')
const enablingAlerts = ref(false)

const alertLabel = computed(() => {
  const labels = {
    on: 'pages.notifications.alerts.on',
    off: 'pages.notifications.alerts.off',
    blocked: 'pages.notifications.alerts.blocked',
    unavailable: 'pages.notifications.alerts.unavailable',
  }
  return labels[alertState.value] ? t(labels[alertState.value]) : '…'
})

function permissionToState(permission) {
  if (permission === 'granted') return 'on'
  if (permission === 'denied') return 'blocked'
  return 'off'
}

async function detectAlerts() {
  if (typeof Notification === 'undefined' || !(await isPushAvailable())) {
    alertState.value = 'unavailable'
    return
  }
  alertState.value = permissionToState(Notification.permission)
}

async function enableAlerts() {
  enablingAlerts.value = true
  try {
    const permission = await Notification.requestPermission()
    alertState.value = permissionToState(permission)
    // Registers this browser's push token now that permission exists.
    if (permission === 'granted') await setupNotificationsRealtime()
  } finally {
    enablingAlerts.value = false
  }
}

/* ---- Infinite loading ------------------------------------------------------------ */

const sentinelEl = ref(null)
let scroller = null
let moreObserver = null

function sentinelInView() {
  const node = sentinelEl.value
  if (!node) return false
  const bottom = scroller ? scroller.getBoundingClientRect().bottom : window.innerHeight
  return node.getBoundingClientRect().top < bottom + 240
}

// A narrow filter can leave a fetched page with nothing visible, so keep
// loading (a few pages at most) while the end of the list stays in view.
async function loadUntilFilled() {
  for (let attempt = 0; attempt < 5 && hasMore.value; attempt += 1) {
    if (!(await loadMore())) break
    await nextTick()
    if (!sentinelInView()) break
  }
}

watch(sentinelEl, (node, previous) => {
  if (!moreObserver) return
  if (previous) moreObserver.unobserve(previous)
  if (node) moreObserver.observe(node)
})

/* ---- Lifecycle ---------------------------------------------------------------------- */

onMounted(() => {
  scroller = rootEl.value?.closest('.shell__page') ?? null
  clockTimer = window.setInterval(() => {
    now.value = Date.now()
  }, 30_000)

  nextTick(measureFilter)
  if (typeof ResizeObserver !== 'undefined' && filterListEl.value) {
    filterResize = new ResizeObserver(measureFilter)
    filterResize.observe(filterListEl.value)
  }

  if (typeof IntersectionObserver !== 'undefined') {
    moreObserver = new IntersectionObserver(
      (observed) => {
        if (observed.some((entry) => entry.isIntersecting) && !loadingMore.value) loadUntilFilled()
      },
      { root: scroller, rootMargin: '0px 0px 240px 0px' },
    )
    if (sentinelEl.value) moreObserver.observe(sentinelEl.value)
  }

  detectAlerts()
  window.setTimeout(ring, 650)
})

onBeforeUnmount(() => {
  flushUndo()
  window.clearInterval(clockTimer)
  filterResize?.disconnect()
  moreObserver?.disconnect()
})
</script>

<style scoped>
.np {
  display: grid;
  /* An implicit auto column would size to the widest child and never shrink. */
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(14px, 1.6vw, 20px);
  max-width: 1060px;
  margin-inline: auto;
  padding-bottom: 96px;
}

/* ---- Hero ------------------------------------------------------------------- */

.nh {
  position: relative;
  border-radius: var(--ot-r-xl);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
  animation: rise 760ms var(--ot-ease-out) both;
}

@keyframes rise {
  0% {
    opacity: 0;
    transform: translateY(-14px);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

.nh__cover {
  position: relative;
  height: 112px;
  overflow: hidden;
  background: linear-gradient(
    115deg,
    #312ac7 0%,
    var(--ot-brand-500) 34%,
    #9b5cf6 64%,
    #f472b6 100%
  );
}

.nh__cover::after {
  content: '';
  position: absolute;
  inset: 0;
  background: linear-gradient(
    100deg,
    transparent 30%,
    rgba(255, 255, 255, 0.24) 50%,
    transparent 70%
  );
  transform: translateX(-100%);
  animation: sheen 7s var(--ot-ease) 1.2s infinite;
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

.nh__orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(40px);
  mix-blend-mode: screen;
  opacity: 0.8;
}

.nh__orb--a {
  width: 280px;
  height: 280px;
  top: -150px;
  inset-inline-start: 4%;
  background: radial-gradient(circle, #67e8f9 0%, transparent 66%);
  animation: orb-a 15s var(--ot-ease) infinite alternate;
}

.nh__orb--b {
  width: 320px;
  height: 320px;
  top: -170px;
  inset-inline-end: 8%;
  background: radial-gradient(circle, #fde68a 0%, transparent 66%);
  animation: orb-b 18s var(--ot-ease) infinite alternate;
}

.nh__orb--c {
  width: 220px;
  height: 220px;
  bottom: -150px;
  inset-inline-start: 42%;
  background: radial-gradient(circle, #f0abfc 0%, transparent 66%);
  animation: orb-c 12s var(--ot-ease) infinite alternate;
}

@keyframes orb-a {
  100% {
    transform: translate3d(130px, 40px, 0) scale(1.2);
  }
}

@keyframes orb-b {
  100% {
    transform: translate3d(-150px, 60px, 0) scale(0.85);
  }
}

@keyframes orb-c {
  100% {
    transform: translate3d(-90px, -50px, 0) scale(1.3);
  }
}

.nh__mesh {
  position: absolute;
  inset: 0;
  background-image: radial-gradient(rgba(255, 255, 255, 0.4) 1px, transparent 1px);
  background-size: 18px 18px;
  -webkit-mask-image: linear-gradient(to bottom, rgba(0, 0, 0, 0.85), transparent 90%);
  mask-image: linear-gradient(to bottom, rgba(0, 0, 0, 0.85), transparent 90%);
  animation: mesh 40s linear infinite;
}

@keyframes mesh {
  to {
    background-position: 180px 0;
  }
}

.nh__body {
  position: relative;
  display: flex;
  align-items: flex-end;
  gap: 20px;
  padding: 0 28px 20px;
}

/* ---- Bell ---------------------------------------------------------------------- */

.nh__bell {
  position: relative;
  display: grid;
  place-items: center;
  width: 96px;
  height: 96px;
  flex-shrink: 0;
  margin-top: -48px;
  border-radius: 30px;
  border: 4px solid var(--ot-surface);
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  color: #fff;
  box-shadow: var(--ot-shadow-lg);
  animation: bell-pop 900ms var(--ot-ease-spring) 200ms both;
}

@keyframes bell-pop {
  0% {
    opacity: 0;
    transform: translateY(18px) scale(0.6) rotate(-10deg);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

.nh__bell-icon {
  font-size: 38px;
  transform-origin: 50% 8%;
}

.nh__bell-icon.is-ringing {
  animation: ring 1.2s var(--ot-ease);
}

@keyframes ring {
  0%,
  100% {
    transform: rotate(0);
  }
  10% {
    transform: rotate(18deg);
  }
  22% {
    transform: rotate(-16deg);
  }
  34% {
    transform: rotate(12deg);
  }
  46% {
    transform: rotate(-9deg);
  }
  58% {
    transform: rotate(6deg);
  }
  70% {
    transform: rotate(-3deg);
  }
}

/* Radar ripples only while something is unread. */
.nh__ripple {
  position: absolute;
  inset: -4px;
  border-radius: 30px;
  border: 2px solid color-mix(in srgb, var(--ot-brand-500) 55%, transparent);
  opacity: 0;
}

.nh__bell.has-unread .nh__ripple {
  animation: ripple 2.6s var(--ot-ease-out) infinite;
}

.nh__bell.has-unread .nh__ripple--late {
  animation-delay: 1.3s;
}

@keyframes ripple {
  0% {
    transform: scale(1);
    opacity: 0.8;
  }
  100% {
    transform: scale(1.5);
    opacity: 0;
  }
}

.nh__badge {
  position: absolute;
  top: -8px;
  inset-inline-end: -10px;
  display: grid;
  place-items: center;
  min-width: 30px;
  height: 30px;
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  border: 3px solid var(--ot-surface);
  background: linear-gradient(140deg, #fb7185, #e11d48);
  color: #fff;
  font-size: 0.78rem;
  font-weight: 800;
  box-shadow: 0 6px 16px -4px rgba(225, 29, 72, 0.6);
}

.pop-enter-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-slow) var(--ot-ease-spring);
}

.pop-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease);
}

.pop-enter-from,
.pop-leave-to {
  opacity: 0;
  transform: scale(0.3);
}

.nh__text {
  flex: 1;
  min-width: 0;
  padding-top: 14px;
  animation: text-in 700ms var(--ot-ease-out) 320ms both;
}

@keyframes text-in {
  0% {
    opacity: 0;
    transform: translateY(10px);
  }
  100% {
    opacity: 1;
    transform: none;
  }
}

.nh__title {
  margin: 0;
  font-size: clamp(1.25rem, 2vw, 1.6rem);
  font-weight: 800;
  letter-spacing: -0.03em;
  color: var(--ot-text);
}

.nh__subtitle {
  margin: 3px 0 0;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.nh__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  flex-shrink: 0;
  animation: text-in 700ms var(--ot-ease-out) 420ms both;
}

/* ---- Stats: four equal cells divided by hairlines -------------------------------- */

.nh__stats {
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
  animation: text-in 640ms var(--ot-ease-out) both;
  animation-delay: calc(480ms + var(--s) * 70ms);
}

.stat:first-child {
  border-inline-start: none;
}

.stat__label {
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.12em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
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

.stat__alert {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  margin: 0;
  min-height: 36px;
}

.alert-state {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text-muted);
}

.alert-state__dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ot-text-faint);
}

.alert-state.is-on {
  color: #047857;
}

.alert-state.is-on .alert-state__dot {
  background: var(--ot-emerald);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-emerald) 25%, transparent);
  animation: blink 2s var(--ot-ease) infinite;
}

.alert-state.is-blocked {
  color: #be123c;
}

.alert-state.is-blocked .alert-state__dot {
  background: var(--ot-danger);
}

.alert-enable {
  height: 28px;
  padding: 0 12px;
  border: none;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-brand-500) 12%, transparent);
  color: var(--ot-brand-700);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.alert-enable:hover:not(:disabled) {
  background: color-mix(in srgb, var(--ot-brand-500) 20%, transparent);
  transform: translateY(-1px);
}

.alert-enable:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@keyframes blink {
  50% {
    opacity: 0.4;
  }
}

/* ---- Filter bar (sticky) --------------------------------------------------------- */

.fbar {
  position: sticky;
  top: 0;
  z-index: 6;
  display: flex;
  align-items: center;
  gap: 12px;
  padding-block: 8px;
  background: color-mix(in srgb, var(--ot-bg) 86%, transparent);
  backdrop-filter: blur(12px);
  -webkit-backdrop-filter: blur(12px);
  animation: text-in 640ms var(--ot-ease-out) 380ms both;
}

.fbar__list {
  position: relative;
  display: flex;
  gap: 2px;
  flex: 1;
  min-width: 0;
  padding: 4px;
  border-radius: 14px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xs);
  overflow-x: auto;
  scrollbar-width: none;
}

.fbar__list::-webkit-scrollbar {
  display: none;
}

/* Physical left + translateX follow offsetLeft, which is the same in both directions. */
.fbar__indicator {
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

.fbar__indicator.is-ready {
  opacity: 1;
}

.fbar__tab {
  position: relative;
  z-index: 1;
  display: inline-flex;
  align-items: center;
  gap: 7px;
  flex-shrink: 0;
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

.fbar__tab:hover:not(.is-active) {
  color: var(--ot-text);
}

.fbar__tab.is-active {
  color: #fff;
}

.fbar__tab:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.fbar__count {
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

.fbar__tab.is-active .fbar__count {
  background: rgba(255, 255, 255, 0.22);
  color: #fff;
}

.fbar__live {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  flex-shrink: 0;
  font-size: var(--ot-t-xs);
  font-weight: 800;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: #047857;
}

.fbar__live-dot {
  position: relative;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ot-emerald);
}

.fbar__live-dot::after {
  content: '';
  position: absolute;
  inset: -4px;
  border-radius: 50%;
  border: 2px solid var(--ot-emerald);
  animation: ping 1.8s var(--ot-ease-out) infinite;
}

@keyframes ping {
  0% {
    transform: scale(0.5);
    opacity: 0.9;
  }
  100% {
    transform: scale(1.8);
    opacity: 0;
  }
}

/* ---- Day groups: one card per day, rows divided by hairlines ----------------------- */

.groups {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: clamp(14px, 1.6vw, 20px);
}

.group {
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
}

.group__head {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 14px 26px;
  border-bottom: 1px solid var(--ot-border-soft);
  background: var(--ot-surface-2);
}

.group__title {
  margin: 0;
  font-size: 0.7rem;
  font-weight: 800;
  letter-spacing: 0.14em;
  text-transform: uppercase;
  color: var(--ot-text-muted);
}

.group__count {
  display: grid;
  place-items: center;
  min-width: 22px;
  height: 20px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-brand-500) 11%, transparent);
  color: var(--ot-brand-700);
  font-size: 0.68rem;
  font-weight: 800;
}

.group__list {
  margin: 0;
  padding: 0;
  list-style: none;
}

/* Deleted rows fold away; their neighbours close the gap as it happens. */
.row-enter-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-slow) var(--ot-ease-out);
}

.row-leave-active {
  transition:
    opacity 220ms var(--ot-ease),
    transform 260ms var(--ot-ease),
    max-height 360ms var(--ot-ease-out) 80ms,
    border-color 360ms var(--ot-ease);
  max-height: var(--row-h, 400px);
}

.row-enter-from {
  opacity: 0;
  transform: translateY(-10px);
}

.row-leave-to {
  opacity: 0;
  transform: translateX(-28px);
  max-height: 0;
  border-color: transparent;
}

html[dir='rtl'] .row-leave-to {
  transform: translateX(28px);
}

.group-enter-active,
.group-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.group-enter-from,
.group-leave-to {
  opacity: 0;
  transform: scale(0.98);
}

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

.empty-action {
  margin-top: 10px;
}

/* ---- Skeleton ------------------------------------------------------------------------ */

.skeleton {
  display: flex;
  align-items: flex-start;
  gap: 14px;
  padding: 18px 26px;
  border-top: 1px solid var(--ot-border-soft);
  animation: text-in 500ms var(--ot-ease-out) both calc(var(--i) * 70ms);
}

.skeleton:first-child {
  border-top: none;
}

.skeleton__icon,
.skeleton__line {
  background: linear-gradient(
    90deg,
    var(--ot-surface-3) 0%,
    var(--ot-border) 50%,
    var(--ot-surface-3) 100%
  );
  background-size: 200% 100%;
  animation: shimmer 1.3s linear infinite;
}

.skeleton__icon {
  width: 42px;
  height: 42px;
  flex-shrink: 0;
  border-radius: 50%;
}

.skeleton__lines {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 8px;
  flex: 1;
  padding-top: 2px;
}

.skeleton__line {
  height: 10px;
  border-radius: var(--ot-r-pill);
}

.skeleton__line--short {
  width: 22%;
}

.skeleton__line--mid {
  width: 58%;
}

@keyframes shimmer {
  to {
    background-position: -200% 0;
  }
}

/* ---- Load more -------------------------------------------------------------------------- */

.more {
  display: flex;
  justify-content: center;
  padding-top: 4px;
}

/* ---- Undo snackbar: centred over the content pane, not the viewport -------------------- */

.snack {
  position: fixed;
  bottom: 22px;
  inset-inline-start: calc(50% + var(--sb-track, 0px) / 2);
  z-index: 50;
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 10px 10px 10px 18px;
  padding-inline: 18px 10px;
  border-radius: var(--ot-r-pill);
  background: #15173a;
  color: #fff;
  box-shadow: var(--ot-shadow-xl);
  overflow: hidden;
  transform: translateX(-50%);
}

html[dir='rtl'] .snack {
  transform: translateX(50%);
}

.snack__icon {
  font-size: 15px;
  color: #fda4af;
}

.snack__text {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  white-space: nowrap;
}

.snack__undo {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 34px;
  padding: 0 14px;
  border: none;
  border-radius: var(--ot-r-pill);
  background: rgba(255, 255, 255, 0.12);
  color: #fff;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 800;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.snack__undo:hover {
  background: rgba(255, 255, 255, 0.22);
}

.snack__undo:focus-visible {
  outline: none;
  box-shadow: 0 0 0 3px rgba(255, 255, 255, 0.35);
}

/* Drains over the undo window. */
.snack__timer {
  position: absolute;
  inset-inline: 0;
  bottom: 0;
  height: 3px;
  background: linear-gradient(90deg, var(--ot-cyan), var(--ot-brand-400));
  transform-origin: left center;
  animation: drain var(--undo-ms) linear forwards;
}

html[dir='rtl'] .snack__timer {
  transform-origin: right center;
}

@keyframes drain {
  from {
    transform: scaleX(1);
  }
  to {
    transform: scaleX(0);
  }
}

.snack-enter-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    translate var(--ot-d-slow) var(--ot-ease-spring);
}

.snack-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    translate var(--ot-d-base) var(--ot-ease);
}

.snack-enter-from,
.snack-leave-to {
  opacity: 0;
  translate: 0 24px;
}

/* ---- Responsive --------------------------------------------------------------------------- */

@media (max-width: 900px) {
  .nh__stats {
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
  .nh__cover {
    height: 96px;
  }

  .nh__body {
    flex-direction: column;
    align-items: center;
    gap: 10px;
    padding: 0 18px 18px;
    text-align: center;
  }

  .nh__bell {
    width: 84px;
    height: 84px;
    margin-top: -42px;
    border-radius: 26px;
  }

  .nh__ripple {
    border-radius: 26px;
  }

  .nh__text {
    padding-top: 0;
  }

  .nh__actions {
    justify-content: center;
  }

  .stat {
    padding: 14px 18px;
  }

  .group__head {
    padding: 12px 18px;
  }

  .fbar__live {
    display: none;
  }

  .skeleton {
    padding: 16px 18px;
  }
}

@media (max-width: 520px) {
  .snack {
    inset-inline: 12px;
    transform: none;
    justify-content: space-between;
  }

  html[dir='rtl'] .snack {
    transform: none;
  }
}
</style>
