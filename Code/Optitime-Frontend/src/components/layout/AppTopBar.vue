<template>
  <header class="tb">
    <div class="tb__left">
      <button
        type="button"
        class="tb__burger"
        :aria-label="toggleLabel"
        :title="isMobile ? toggleLabel : `${toggleLabel} (${t('nav.sidebar.shortcut')})`"
        :aria-expanded="!collapsed"
        @click="$emit('toggle-sidebar')"
      >
        <i :class="toggleIcon" aria-hidden="true"></i>
      </button>

      <div class="tb__meta">
        <nav class="tb__crumbs" :aria-label="t('common.appName')">
          <span>{{ t('common.appName') }}</span>
          <i :class="crumbIcon" aria-hidden="true"></i>
          <span class="tb__crumb-active">{{ pageTitle }}</span>
        </nav>
        <h1 class="tb__title">{{ pageTitle }}</h1>
      </div>
    </div>

    <div class="tb__right">
      <div
        v-if="canSearch"
        ref="searchBoxRef"
        class="tb__search"
        :class="{ 'is-focused': searchFocused }"
      >
        <i class="bi bi-search" aria-hidden="true"></i>
        <input
          ref="searchRef"
          v-model="search.term.value"
          type="search"
          class="tb__search-input"
          role="combobox"
          aria-haspopup="listbox"
          :aria-expanded="searchOpen ? 'true' : 'false'"
          autocomplete="off"
          :placeholder="t('nav.topbar.quickSearch')"
          :aria-label="t('nav.topbar.quickSearch')"
          @focus="onSearchFocus"
          @keydown.down.prevent="search.move(1)"
          @keydown.up.prevent="search.move(-1)"
          @keydown.enter.prevent="openHighlighted"
          @keydown.esc="closeSearch"
        />
        <button
          v-if="search.term.value"
          type="button"
          class="tb__search-clear"
          :aria-label="t('nav.search.clear')"
          @click="clearSearch"
        >
          <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
        <kbd v-else class="tb__kbd">{{ t('nav.topbar.searchShortcut') }}</kbd>

        <GlobalSearchPanel
          :busy="search.busy.value"
          :empty="search.empty.value"
          :failed="search.failed.value"
          :groups="search.groups.value"
          :highlighted="search.highlighted.value"
          :min-length="search.minLength.value"
          :open="searchOpen"
          :rows="search.rows.value"
          :term="search.term.value"
          :too-short="search.tooShort.value"
          @choose="openResult"
          @point="pointAt"
        />
      </div>

      <button
        type="button"
        class="tb__pill"
        :title="t('nav.topbar.languageToggle')"
        :aria-label="t('nav.topbar.languageToggle')"
        @click="toggleLocale"
      >
        <i class="bi bi-translate" aria-hidden="true"></i>
        <span class="tb__pill-text">{{ uiStore.locale.toUpperCase() }}</span>
      </button>

      <div ref="notificationsMenuRef" class="tb__wrap">
        <button
          type="button"
          class="tb__icon-btn"
          :class="{ 'is-open': isNotificationsMenuOpen }"
          :aria-label="t('nav.topbar.notifications')"
          :title="t('nav.topbar.notifications')"
          @click="toggleNotificationsMenu"
        >
          <i class="bi bi-bell" aria-hidden="true"></i>
          <span v-if="unreadCount > 0" class="tb__badge">
            {{ unreadCount > 99 ? '99+' : unreadCount }}
          </span>
        </button>

        <transition name="pop">
          <div v-if="isNotificationsMenuOpen" class="panel panel--notif">
            <header class="panel__head">
              <strong>{{ t('nav.topbar.notifications') }}</strong>
              <button v-if="unreadCount" type="button" class="panel__link" @click="markAllAsRead">
                {{ t('nav.topbar.markAllRead') }}
              </button>
            </header>

            <div v-if="topNotifications.length" class="panel__list">
              <button
                v-for="(item, index) in topNotifications"
                :key="item.id"
                type="button"
                class="notif"
                :class="{ 'is-unread': !item.is_read }"
                :style="{ '--i': index }"
                @click="openNotification(item)"
              >
                <span class="notif__dot"></span>
                <span class="notif__body">
                  <span class="notif__title">{{ item.view.title }}</span>
                  <small class="notif__time">{{ formatDate(item.created_at) }}</small>
                </span>
              </button>
            </div>
            <p v-else class="panel__empty">
              <i class="bi bi-bell-slash" aria-hidden="true"></i>
              {{ t('pages.notifications.empty') }}
            </p>

            <button type="button" class="panel__all" @click="goToNotifications">
              {{ t('nav.topbar.viewAllNotifications') }}
            </button>
          </div>
        </transition>
      </div>

      <div ref="userMenuRef" class="tb__wrap">
        <button
          type="button"
          class="tb__avatar-btn"
          :class="{ 'is-open': isUserMenuOpen }"
          :aria-label="t('nav.topbar.userMenu')"
          @click="toggleUserMenu"
        >
          <img
            v-if="userAvatarUrl"
            class="tb__avatar tb__avatar--img"
            :src="userAvatarUrl"
            alt=""
          />
          <span v-else class="tb__avatar" :style="{ background: roleColor }">{{
            userInitial
          }}</span>
        </button>

        <transition name="pop">
          <div
            v-if="isUserMenuOpen"
            class="panel panel--user"
            :class="{ 'panel--roles': authStore.roles.length > 1 }"
          >
            <div class="panel__id">
              <span class="panel__id-label">{{ t('nav.topbar.signedInAs') }}</span>
              <span class="panel__id-name">{{ displayName }}</span>
              <span class="panel__id-mail">{{ authStore.user?.email || '' }}</span>
            </div>

            <!-- Several roles: the interface works as one of them at a time. -->
            <RoleSwitcher v-if="authStore.roles.length > 1" @switched="onRoleSwitched" />

            <button type="button" class="menu-row" @click="goToSettings">
              <i class="bi bi-gear-fill" aria-hidden="true"></i>
              <span>{{ t('routes.userSettings') }}</span>
            </button>
            <button type="button" class="menu-row menu-row--danger" @click="handleLogout">
              <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
              <span>{{ t('common.actions.logout') }}</span>
            </button>
          </div>
        </transition>
      </div>
    </div>
  </header>
</template>

<script setup>
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import { roleName } from '@/lib/roleLabels'
import RoleSwitcher from '@/features/account/ui/components/RoleSwitcher.vue'
import { presentNotification } from '@/features/notifications/lib/presentNotification'
import { useNotificationsStore } from '@/features/notifications/model/stores/notifications.store'
import { canSearchAnything, routeFor } from '@/features/search/lib/searchTargets'
import { useGlobalSearch } from '@/features/search/model/composables/useGlobalSearch'
import GlobalSearchPanel from '@/features/search/ui/components/GlobalSearchPanel.vue'
import { useAuthStore } from '@/store/auth.store'
import { useUiStore } from '@/store/ui.store'

const props = defineProps({
  pageTitle: { type: String, required: true },
  roleColor: { type: String, default: 'var(--ot-brand-500)' },
  userInitial: { type: String, default: '?' },
  userAvatar: { type: String, default: '' },
  isMobile: { type: Boolean, default: false },
  collapsed: { type: Boolean, default: false },
})

const emit = defineEmits(['toggle-sidebar'])

const { t, te, locale } = useI18n()
const router = useRouter()
const authStore = useAuthStore()
const uiStore = useUiStore()
const notificationsStore = useNotificationsStore()
notificationsStore.ensureInitialized()
const toast = useToast()

/** The name in the interface language when the account has both. */
const displayName = computed(() => {
  const user = authStore.user
  if (!user) return ''
  return locale.value === 'en' ? user.name_en || user.name : user.name || user.name_en
})

/** A different role may not reach the screen on show, so start from its home. */
function onRoleSwitched(role) {
  closeMenus()
  toast.success(t('account.roleSwitcher.switched', { role: roleName(role) }))
  router.push({ name: 'dashboard' })
}

const search = useGlobalSearch()
// A role that may open none of the screens the search leads to would only ever
// be told "nothing matches", so it is not offered a box at all.
const canSearch = computed(() => canSearchAnything(authStore.permissions))
const searchFocused = ref(false)
const searchRef = ref(null)
const searchBoxRef = ref(null)

/** Open whenever the box is being used, even before the first answer. */
const searchOpen = computed(() => searchFocused.value && search.term.value.trim().length > 0)

function onSearchFocus() {
  searchFocused.value = true
  closeMenus()
}

function closeSearch() {
  searchFocused.value = false
  searchRef.value?.blur()
}

function clearSearch() {
  search.term.value = ''
  search.clear()
  searchRef.value?.focus()
}

function pointAt({ type, item }) {
  const at = search.rows.value.findIndex(
    (row) => row.type === type && `${row.item.id}` === `${item.id}`,
  )
  if (at >= 0) search.cursor.value = at
}

/**
 * Opens a result: the screen it lives on, with the same words in that
 * screen's own search box, so the person can see why they landed there.
 */
function openResult({ type, item }) {
  const target = routeFor(item, type)
  closeSearch()
  search.term.value = ''
  search.clear()
  if (target) router.push(target)
}

function openHighlighted() {
  const row = search.highlighted.value
  if (row) openResult(row)
}
const isNotificationsMenuOpen = ref(false)
const isUserMenuOpen = ref(false)
const notificationsMenuRef = ref(null)
const userMenuRef = ref(null)

const crumbIcon = computed(() => (uiStore.isRtl ? 'bi bi-chevron-left' : 'bi bi-chevron-right'))

const toggleLabel = computed(() => {
  if (props.isMobile) return t('nav.sidebar.open')
  return props.collapsed ? t('nav.sidebar.expand') : t('nav.sidebar.collapse')
})

const toggleIcon = computed(() => {
  if (props.isMobile) return 'bi bi-list'
  return props.collapsed ? 'bi bi-layout-sidebar' : 'bi bi-layout-sidebar-inset'
})
const unreadCount = computed(() => notificationsStore.unreadCount)
// Titles are localized from type + payload; the backend only stores English.
const topNotifications = computed(() =>
  [...notificationsStore.notifications]
    .sort((a, b) => new Date(b.created_at).getTime() - new Date(a.created_at).getTime())
    .slice(0, 5)
    .map((item) => ({ ...item, view: presentNotification(item, { t, te, locale: locale.value }) })),
)
const userAvatarUrl = computed(() => props.userAvatar || authStore.user?.avatar_url || '')

function toggleLocale() {
  uiStore.setLocale(uiStore.locale === 'ar' ? 'en' : 'ar')
}

function toggleNotificationsMenu() {
  isNotificationsMenuOpen.value = !isNotificationsMenuOpen.value
  if (isNotificationsMenuOpen.value) isUserMenuOpen.value = false
}

function toggleUserMenu() {
  isUserMenuOpen.value = !isUserMenuOpen.value
  if (isUserMenuOpen.value) isNotificationsMenuOpen.value = false
}

function closeMenus() {
  isNotificationsMenuOpen.value = false
  isUserMenuOpen.value = false
}

function handleDocumentClick(event) {
  const target = event.target
  if (searchBoxRef.value?.contains(target)) return
  searchFocused.value = false
  if (notificationsMenuRef.value?.contains(target)) return
  if (userMenuRef.value?.contains(target)) return
  closeMenus()
}

function handleKeydown(event) {
  const withModifier = event.ctrlKey || event.metaKey

  if (withModifier && event.key.toLowerCase() === 'k') {
    if (!canSearch.value) return
    event.preventDefault()
    searchRef.value?.focus()
    return
  }
  if (withModifier && event.key.toLowerCase() === 'b') {
    event.preventDefault()
    emit('toggle-sidebar')
    return
  }
  if (event.key === 'Escape') {
    closeMenus()
    closeSearch()
  }
}

async function openNotification(notification) {
  await notificationsStore.markNotificationAsRead(notification.id)
  closeMenus()
  // Only in-app paths are followed (the presenter drops anything else).
  router.push(notification.view?.route || '/notifications')
}

async function markAllAsRead() {
  await notificationsStore.markAllNotificationsAsRead()
}

function goToNotifications() {
  closeMenus()
  router.push({ name: 'notifications' })
}

function goToSettings() {
  closeMenus()
  router.push({ name: 'user-settings' })
}

async function handleLogout() {
  closeMenus()
  await authStore.logout()
  router.push('/login')
}

function formatDate(value) {
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) return value
  return date.toLocaleString(locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-GB', {
    month: 'short',
    day: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
  })
}

onMounted(() => {
  document.addEventListener('click', handleDocumentClick)
  window.addEventListener('keydown', handleKeydown)
})

onBeforeUnmount(() => {
  document.removeEventListener('click', handleDocumentClick)
  window.removeEventListener('keydown', handleKeydown)
})
</script>

<style scoped>
/* Pinned by the shell frame, not by sticky positioning: it is a fixed-height
   flex child above the only scrolling region. */
.tb {
  position: relative;
  z-index: 40;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-4);
  flex-shrink: 0;
  padding: 0 clamp(12px, 1.6vw, 22px);
  height: 68px;
  background: var(--ot-surface);
  border-bottom: 1px solid var(--ot-border);
}

/* ---- Left ---------------------------------------------------------------- */

.tb__left {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  min-width: 0;
}

.tb__burger {
  display: grid;
  place-items: center;
  width: 38px;
  height: 38px;
  flex-shrink: 0;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-2);
  color: var(--ot-text-muted);
  font-size: 16px;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.tb__burger:hover {
  background: rgba(109, 94, 252, 0.09);
  border-color: var(--ot-brand-300);
  color: var(--ot-brand-600);
}

.tb__burger:focus-visible {
  outline: 2px solid var(--ot-brand-500);
  outline-offset: 2px;
}

.tb__meta {
  min-width: 0;
}

.tb__crumbs {
  display: flex;
  align-items: center;
  gap: 5px;
  font-size: 0.68rem;
  color: var(--ot-text-faint);
  font-weight: 600;
}

.tb__crumb-active {
  color: var(--ot-brand-600);
  font-weight: 700;
}

.tb__title {
  margin: 1px 0 0;
  font-size: var(--ot-t-md);
  font-weight: 800;
  letter-spacing: -0.02em;
  color: var(--ot-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* ---- Right --------------------------------------------------------------- */

.tb__right {
  display: flex;
  align-items: center;
  gap: 9px;
  min-width: 0;
}

.tb__search {
  /* The results hang from the box itself, so they follow it as it grows. */
  position: relative;
  display: flex;
  align-items: center;
  gap: 9px;
  width: clamp(180px, 24vw, 320px);
  padding: 0 12px;
  height: 40px;
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-3);
  border: 1.5px solid transparent;
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    background var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.tb__search.is-focused {
  background: var(--ot-surface);
  border-color: var(--ot-brand-400);
  box-shadow: var(--ot-ring);
}

.tb__search > i {
  color: var(--ot-text-faint);
  font-size: 14px;
  transition: color var(--ot-d-base) var(--ot-ease);
}

.tb__search.is-focused > i {
  color: var(--ot-brand-500);
}

.tb__search-input {
  flex: 1;
  min-width: 0;
  border: none;
  background: transparent;
  outline: none;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
}

.tb__search-input::placeholder {
  color: var(--ot-text-faint);
  font-weight: 500;
}

.tb__search-input::-webkit-search-cancel-button {
  appearance: none;
}

/* Takes the shortcut's place once there is something to clear. */
.tb__search-clear {
  flex-shrink: 0;
  display: grid;
  place-items: center;
  inline-size: 22px;
  block-size: 22px;
  border: none;
  border-radius: 50%;
  background: var(--ot-surface);
  color: var(--ot-text-faint);
  font-size: 0.62rem;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.tb__search-clear:hover,
.tb__search-clear:focus-visible {
  background: var(--ot-surface-2);
  color: var(--ot-text);
  outline: none;
}

.tb__kbd {
  flex-shrink: 0;
  padding: 3px 7px;
  border-radius: 6px;
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  font-family: inherit;
  font-size: 0.6rem;
  font-weight: 700;
  color: var(--ot-text-faint);
  white-space: nowrap;
}

.tb__search.is-focused .tb__kbd {
  opacity: 0;
}

.tb__pill,
.tb__icon-btn,
.tb__avatar-btn {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 7px;
  height: 40px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  font: inherit;
  font-weight: 800;
  cursor: pointer;
  transition:
    transform var(--ot-d-base) var(--ot-ease-spring),
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.tb__pill {
  padding: 0 12px;
  font-size: var(--ot-t-xs);
}

.tb__icon-btn {
  position: relative;
  width: 40px;
  font-size: 16px;
}

.tb__pill:hover,
.tb__icon-btn:hover,
.tb__avatar-btn:hover {
  transform: translateY(-1px);
  border-color: var(--ot-brand-300);
  color: var(--ot-brand-600);
  background: var(--ot-surface-2);
}

.tb__icon-btn.is-open,
.tb__avatar-btn.is-open {
  border-color: var(--ot-brand-400);
  color: var(--ot-brand-600);
  background: rgba(109, 94, 252, 0.08);
}

.tb__badge {
  position: absolute;
  top: -5px;
  inset-inline-end: -5px;
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-danger);
  border: 2px solid var(--ot-surface);
  color: #fff;
  font-size: 0.58rem;
  font-weight: 800;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  animation: badge-pop 500ms var(--ot-ease-spring);
}

@keyframes badge-pop {
  0% {
    transform: scale(0);
  }
  100% {
    transform: scale(1);
  }
}

.tb__avatar-btn {
  width: 40px;
  padding: 0;
  overflow: hidden;
}

.tb__avatar {
  display: grid;
  place-items: center;
  width: 100%;
  height: 100%;
  color: #fff;
  font-size: var(--ot-t-sm);
  font-weight: 800;
}

.tb__avatar--img {
  object-fit: cover;
}

.tb__wrap {
  position: relative;
}

/* ---- Dropdowns -------------------------------------------------------------- */

.panel {
  position: absolute;
  top: calc(100% + 10px);
  inset-inline-end: 0;
  width: 300px;
  max-width: min(300px, calc(100vw - 24px));
  padding: 8px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-lg);
  z-index: 60;
}

.panel--user {
  width: 240px;
}

.panel--roles {
  width: 300px;
}

.panel__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: var(--ot-s-2);
  padding: 6px 8px 10px;
  border-bottom: 1px solid var(--ot-border-soft);
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.panel__link {
  border: none;
  background: transparent;
  color: var(--ot-brand-600);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  cursor: pointer;
}

.panel__link:hover {
  text-decoration: underline;
}

.panel__list {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 3px;
  margin-top: 8px;
}

.notif {
  display: flex;
  align-items: flex-start;
  gap: 9px;
  width: 100%;
  padding: 9px;
  border: none;
  border-radius: var(--ot-r-sm);
  background: transparent;
  text-align: start;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
  animation: row-in 380ms var(--ot-ease-out) both calc(var(--i) * 45ms);
}

@keyframes row-in {
  0% {
    opacity: 0;
    transform: translateY(-5px);
  }
  100% {
    opacity: 1;
    transform: translateY(0);
  }
}

.notif:hover {
  background: var(--ot-surface-2);
}

.notif__dot {
  width: 7px;
  height: 7px;
  margin-top: 5px;
  flex-shrink: 0;
  border-radius: 50%;
  background: var(--ot-border-strong);
}

.notif.is-unread .notif__dot {
  background: var(--ot-brand-500);
  box-shadow: 0 0 0 3px rgba(109, 94, 252, 0.16);
}

.notif__body {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 2px;
  min-width: 0;
}

.notif__title {
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.notif__time {
  font-size: 0.62rem;
  color: var(--ot-text-faint);
}

.panel__empty {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 6px;
  margin: 0;
  padding: var(--ot-s-6) 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

.panel__empty i {
  font-size: 18px;
  opacity: 0.6;
}

.panel__all {
  width: 100%;
  margin-top: 8px;
  padding: 9px;
  border: none;
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.panel__all:hover {
  background: rgba(109, 94, 252, 0.1);
  color: var(--ot-brand-600);
}

.panel__id {
  display: grid;
  /* An implicit auto column is sized to the widest child and never shrinks. */
  grid-template-columns: minmax(0, 1fr);
  gap: 1px;
  padding: 8px 10px 12px;
  border-bottom: 1px solid var(--ot-border-soft);
  margin-bottom: 6px;
}

.panel__id-label {
  font-size: 0.58rem;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.panel__id-name {
  font-size: var(--ot-t-sm);
  font-weight: 800;
  color: var(--ot-text);
  overflow: hidden;
  text-overflow: ellipsis;
}

.panel__id-mail {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  overflow: hidden;
  text-overflow: ellipsis;
  direction: ltr;
  text-align: start;
}

.menu-row {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  padding: 9px 10px;
  border: none;
  border-radius: var(--ot-r-sm);
  background: transparent;
  color: var(--ot-text-muted);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 700;
  text-align: start;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.menu-row i {
  font-size: 15px;
}

.menu-row:hover {
  background: var(--ot-surface-2);
  color: var(--ot-text);
}

.menu-row--danger {
  color: #b91c1c;
}

.menu-row--danger:hover {
  background: rgba(251, 113, 133, 0.12);
  color: #991b1b;
}

.pop-enter-active,
.pop-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
  transform-origin: top right;
}

html[dir='rtl'] .pop-enter-active,
html[dir='rtl'] .pop-leave-active {
  transform-origin: top left;
}

.pop-enter-from,
.pop-leave-to {
  opacity: 0;
  transform: translateY(-8px) scale(0.95);
}

/* ---- Responsive --------------------------------------------------------------- */

@media (max-width: 1100px) {
  .tb__kbd {
    display: none;
  }
}

@media (max-width: 900px) {
  .tb__search {
    width: 44px;
    padding: 0;
    justify-content: center;
  }

  .tb__search-input {
    display: none;
  }

  .tb__search.is-focused {
    width: clamp(180px, 40vw, 260px);
    padding: 0 12px;
    justify-content: flex-start;
  }

  .tb__search.is-focused .tb__search-input {
    display: block;
  }

  .tb__pill-text {
    display: none;
  }

  .tb__pill {
    width: 40px;
    padding: 0;
  }
}

@media (max-width: 620px) {
  .tb__crumbs {
    display: none;
  }

  .tb {
    padding-inline: 14px;
  }
}

@media (prefers-reduced-motion: reduce) {
  .tb__pill,
  .tb__icon-btn,
  .tb__avatar-btn,
  .notif,
  .tb__badge {
    animation: none;
    transition: none;
  }
}
</style>
