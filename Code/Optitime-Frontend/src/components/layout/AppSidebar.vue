<template>
  <div ref="sbEl" class="sb" :class="{ 'is-collapsed': collapsed, 'is-mobile': mobileMode }">
    <header class="sb__head">
      <RouterLink class="sb__brand" :to="{ name: 'dashboard' }" @click="emit('navigate')">
        <BrandMark />
        <span class="sb__brand-text">
          <span class="sb__brand-name">{{ t('common.appName') }}</span>
          <span class="sb__brand-role">{{ roleLabel }}</span>
        </span>
      </RouterLink>

      <button
        v-if="mobileMode"
        type="button"
        class="sb__close"
        :aria-label="t('nav.sidebar.close')"
        @click="emit('close-mobile')"
      >
        <i class="bi bi-x-lg" aria-hidden="true"></i>
      </button>
    </header>

    <!-- Its own scroll context: overscroll is contained so reaching either
         end never starts scrolling the page behind it. -->
    <nav class="sb__nav" :aria-label="t('nav.sections.home')" @scroll.passive="hideFloating">
      <!-- Find a page by name; fold or unfold every group at once -->
      <div v-if="!railMode" class="sb__tools">
        <label class="sb__find">
          <i class="bi bi-search" aria-hidden="true"></i>
          <input
            v-model="query"
            v-no-autofill
            type="search"
            spellcheck="false"
            :aria-label="t('nav.sidebar.filter')"
            :placeholder="t('nav.sidebar.filter')"
            @keydown.esc.stop="query = ''"
          />
          <button
            v-if="query"
            type="button"
            class="sb__find-clear"
            :aria-label="t('nav.sidebar.clearFilter')"
            @click="query = ''"
          >
            <i class="bi bi-x-lg" aria-hidden="true"></i>
          </button>
        </label>
        <button
          v-if="sections.length > 1 && !query"
          type="button"
          class="sb__fold"
          :aria-label="allOpen ? t('nav.sidebar.collapseAll') : t('nav.sidebar.expandAll')"
          :title="allOpen ? t('nav.sidebar.collapseAll') : t('nav.sidebar.expandAll')"
          @click="toggleAll"
        >
          <i
            :class="allOpen ? 'bi bi-arrows-collapse' : 'bi bi-arrows-expand'"
            aria-hidden="true"
          ></i>
        </button>
      </div>

      <section
        v-for="(section, sIndex) in shownSections"
        :key="section.id"
        class="sb__group"
        :class="{ 'is-open': groupOpen(section), 'has-active': groupHasActive(section) }"
        :style="{ '--tone': section.tone || 'var(--ot-brand-500)', '--g': sIndex }"
      >
        <button
          type="button"
          class="sb__ghead"
          :aria-controls="`sb-group-${section.id}`"
          :aria-expanded="groupOpen(section) ? 'true' : 'false'"
          @click="toggleGroup(section)"
        >
          <span class="sb__gicon">
            <i :class="section.icon || 'bi bi-folder2'" aria-hidden="true"></i>
            <span
              v-if="!groupOpen(section) && groupHasActive(section)"
              class="sb__gactive"
              :title="t('nav.sidebar.hasActive')"
            ></span>
          </span>
          <span class="sb__gtitle">{{ t(section.titleKey) }}</span>
          <span
            v-if="!groupOpen(section) && groupBadge(section) > 0"
            class="sb__gbadge"
            :title="t('nav.sidebar.newCount', { count: groupBadge(section) })"
            >{{ groupBadge(section) > 99 ? '99+' : groupBadge(section) }}</span
          >
          <span
            class="sb__gcount"
            :title="t('nav.sidebar.groupItems', { count: section.items.length })"
            >{{ section.items.length }}</span
          >
          <span class="sb__gchev" aria-hidden="true"><i class="bi bi-chevron-down"></i></span>
        </button>

        <div
          :id="`sb-group-${section.id}`"
          class="sb__gbody"
          :inert="groupOpen(section) ? null : ''"
        >
          <div class="sb__ginner">
            <div class="sb__glist">
              <template v-for="(item, iIndex) in section.items" :key="item.id">
                <!-- Plain link -->
                <RouterLink
                  v-if="!item.children?.length"
                  class="sb__link"
                  :style="{ '--i': iIndex }"
                  :to="{ name: item.routeName }"
                  active-class="is-active"
                  :class="{ 'is-active': item.routeName === navName }"
                  @blur="scheduleHide"
                  @click="emit('navigate')"
                  @focus="showFloating(item, $event)"
                  @mouseenter="showFloating(item, $event)"
                  @mouseleave="scheduleHide"
                >
                  <span class="sb__marker" aria-hidden="true"></span>
                  <span class="sb__icon"><i :class="item.icon" aria-hidden="true"></i></span>
                  <span class="sb__label">{{ t(item.labelKey) }}</span>
                  <span
                    v-if="item.badge > 0"
                    class="sb__badge"
                    :title="t('nav.sidebar.newCount', { count: item.badge })"
                  >
                    <span class="sb__badge-text">{{ item.badge > 99 ? '99+' : item.badge }}</span>
                    <span class="ot-visually-hidden">{{
                      t('nav.sidebar.newCount', { count: item.badge })
                    }}</span>
                  </span>
                </RouterLink>

                <!-- Link that unfolds into the sections of its page -->
                <div v-else class="sb__tree" :class="{ 'is-open': isOpen(item) }">
                  <RouterLink v-slot="{ href, navigate }" custom :to="{ name: item.routeName }">
                    <a
                      class="sb__link"
                      :class="{ 'is-active': isOnRoute(item) }"
                      :href="href"
                      :style="{ '--i': iIndex }"
                      :aria-controls="`sb-sub-${item.id}`"
                      :aria-expanded="isOpen(item) ? 'true' : 'false'"
                      @blur="scheduleHide"
                      @click="onParentClick($event, navigate, item)"
                      @focus="showFloating(item, $event)"
                      @mouseenter="showFloating(item, $event)"
                      @mouseleave="scheduleHide"
                    >
                      <span class="sb__marker" aria-hidden="true"></span>
                      <span class="sb__icon"><i :class="item.icon" aria-hidden="true"></i></span>
                      <span class="sb__label">{{ t(item.labelKey) }}</span>
                      <span class="sb__chev" aria-hidden="true"
                        ><i class="bi bi-chevron-down"></i
                      ></span>
                    </a>
                  </RouterLink>

                  <div :id="`sb-sub-${item.id}`" class="sb__sub">
                    <div class="sb__sub-inner">
                      <div
                        class="sb__sub-list"
                        :class="{ 'has-active': activeChildIndex(item) >= 0 }"
                        :style="{ '--sub-active': Math.max(activeChildIndex(item), 0) }"
                      >
                        <span class="sb__guide" aria-hidden="true"></span>
                        <span class="sb__subdot" aria-hidden="true"></span>
                        <RouterLink
                          v-for="(child, cIndex) in item.children"
                          :key="child.id"
                          v-slot="{ href, navigate }"
                          custom
                          :to="{ name: item.routeName, hash: `#${child.id}` }"
                        >
                          <a
                            class="sb__sublink"
                            :class="{ 'is-active': isActiveChild(item, child) }"
                            :href="href"
                            :style="{ '--c': cIndex }"
                            :tabindex="isOpen(item) ? undefined : -1"
                            :aria-current="isActiveChild(item, child) ? 'location' : undefined"
                            @click="onChildClick($event, navigate, child)"
                          >
                            {{ t(child.labelKey) }}
                          </a>
                        </RouterLink>
                      </div>
                    </div>
                  </div>
                </div>
              </template>
            </div>
          </div>
        </div>
      </section>

      <p v-if="query && shownSections.length === 0" class="sb__empty">
        {{ t('nav.sidebar.noMatch') }}
      </p>
      <p v-if="sections.length === 0" class="sb__empty">{{ t('pages.sidebar.empty') }}</p>
    </nav>

    <footer class="sb__foot">
      <div class="sb__user">
        <img
          v-if="userAvatar"
          class="sb__avatar sb__avatar--img"
          :src="userAvatar"
          :alt="userName || ''"
        />
        <span v-else class="sb__avatar" :style="{ '--role': roleColor }">{{ userInitial }}</span>

        <span class="sb__user-text">
          <span class="sb__user-name">{{ userName }}</span>
          <span class="sb__user-role">{{ roleLabel }}</span>
        </span>

        <button
          type="button"
          class="sb__logout"
          :aria-label="t('common.actions.logout')"
          :title="t('common.actions.logout')"
          @click="emit('logout')"
        >
          <i class="bi bi-box-arrow-right" aria-hidden="true"></i>
        </button>
      </div>
    </footer>

    <!-- Collapsed rail only: tooltips and section flyouts are teleported so
         the nav's scroll clipping cannot cut them off. -->
    <Teleport to="body">
      <transition name="sbf">
        <div
          v-if="floating.item"
          class="sbf"
          :class="floating.item.children?.length ? 'sbf--menu' : 'sbf--tip'"
          :style="floatingStyle"
          @mouseenter="cancelHide"
          @mouseleave="scheduleHide"
        >
          <template v-if="floating.item.children?.length">
            <span class="sbf__title">{{ t(floating.item.labelKey) }}</span>
            <RouterLink
              v-for="(child, cIndex) in floating.item.children"
              :key="child.id"
              v-slot="{ href, navigate }"
              custom
              :to="{ name: floating.item.routeName, hash: `#${child.id}` }"
            >
              <a
                class="sbf__link"
                :class="{ 'is-active': isActiveChild(floating.item, child) }"
                :href="href"
                :style="{ '--c': cIndex }"
                @click="onChildClick($event, navigate, child)"
              >
                <i :class="child.icon" aria-hidden="true"></i>
                {{ t(child.labelKey) }}
              </a>
            </RouterLink>
          </template>
          <template v-else>{{ t(floating.item.labelKey) }}</template>
        </div>
      </transition>
    </Teleport>
  </div>
</template>

<script setup>
import { computed, onBeforeUnmount, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { RouterLink, useRoute } from 'vue-router'
import BrandMark from '@/components/common/BrandMark.vue'
import { useSectionNavStore } from '@/features/navigation/model/stores/sectionNav.store'
import { noAutofill as vNoAutofill } from '@/lib/noAutofill'
import { folded } from '@/lib/names'

const props = defineProps({
  sections: { type: Array, default: () => [] },
  roleKey: { type: String, default: 'admin' },
  roleColor: { type: String, default: 'var(--ot-brand-500)' },
  collapsed: { type: Boolean, default: false },
  mobileMode: { type: Boolean, default: false },
  mobileOpen: { type: Boolean, default: false },
  userName: { type: String, default: '' },
  userInitial: { type: String, default: '?' },
  userAvatar: { type: String, default: '' },
})

const emit = defineEmits(['logout', 'navigate', 'close-mobile'])

const { t } = useI18n()
const route = useRoute()
const sectionNav = useSectionNavStore()

const roleLabel = computed(() =>
  props.roleKey ? t(`roles.${props.roleKey}`) : t('pages.dashboard.role'),
)

/* ---- Groups ----------------------------------------------------------------- */

const GROUPS_KEY = 'optitime.sidebar.groups'

// The icon rail has no room for headers: every group shows, divided by a line.
const railMode = computed(() => props.collapsed && !props.mobileMode)

function readOpenGroups() {
  try {
    const stored = JSON.parse(window.localStorage.getItem(GROUPS_KEY) ?? 'null')
    return Array.isArray(stored) ? stored : null
  } catch {
    return null
  }
}

// First visit: the home group, plus whichever group the current page is in
// (added by the route watch below). After that, the groups as they were left.
const openGroups = reactive(new Set(readOpenGroups() ?? ['home']))

function saveOpenGroups() {
  try {
    window.localStorage.setItem(GROUPS_KEY, JSON.stringify([...openGroups]))
  } catch {
    // Storage can be unavailable; the groups then stay as they are for this visit.
  }
}

/** The item the current page belongs to: its own, or the list it was opened from. */
const navName = computed(() => route.meta?.navParent || route.name)

function groupHasActive(section) {
  return section.items.some((item) => item.routeName === navName.value)
}

function groupOpen(section) {
  return railMode.value || Boolean(needle.value) || openGroups.has(section.id)
}

function groupBadge(section) {
  return section.items.reduce((sum, item) => sum + (Number(item.badge) || 0), 0)
}

function toggleGroup(section) {
  if (railMode.value || needle.value) return
  if (openGroups.has(section.id)) openGroups.delete(section.id)
  else openGroups.add(section.id)
  saveOpenGroups()
}

const allOpen = computed(() => props.sections.every((section) => openGroups.has(section.id)))

function toggleAll() {
  if (allOpen.value) openGroups.clear()
  else for (const section of props.sections) openGroups.add(section.id)
  saveOpenGroups()
}

// Arriving on a page unfolds its group, so where you are is always in view.
watch(
  [() => route.name, () => props.sections],
  () => {
    const current = props.sections.find(groupHasActive)
    if (current && !openGroups.has(current.id)) {
      openGroups.add(current.id)
      saveOpenGroups()
    }
  },
  { immediate: true },
)

/* ---- Finding a page by name --------------------------------------------------- */

const query = ref('')

const needle = computed(() => (railMode.value ? '' : folded(query.value)))

function itemMatches(item) {
  return [item.labelKey, ...(item.children ?? []).map((child) => child.labelKey)].some((key) =>
    folded(t(key)).includes(needle.value),
  )
}

// While searching, every group with a match is shown unfolded, and nothing else.
const shownSections = computed(() => {
  if (!needle.value) return props.sections
  return props.sections
    .map((section) => ({ ...section, items: section.items.filter(itemMatches) }))
    .filter((section) => section.items.length > 0)
})

watch(railMode, (rail) => {
  if (rail) query.value = ''
})

/* ---- Sub-menus ------------------------------------------------------------ */

const openIds = reactive(new Set())

function isOnRoute(item) {
  return navName.value === item.routeName
}

function isOpen(item) {
  return openIds.has(item.id)
}

function isActiveChild(item, child) {
  return isOnRoute(item) && sectionNav.active === child.id
}

function activeChildIndex(item) {
  return isOnRoute(item) ? item.children.findIndex((child) => child.id === sectionNav.active) : -1
}

// Unfold the sub-menu of the page you are on; fold it away when you leave.
watch(
  [() => route.name, () => props.sections],
  ([name]) => {
    for (const section of props.sections) {
      for (const item of section.items) {
        if (!item.children?.length) continue
        if (item.routeName === name) openIds.add(item.id)
        else openIds.delete(item.id)
      }
    }
  },
  { immediate: true },
)

function onParentClick(event, navigate, item) {
  if (isOnRoute(item)) {
    event.preventDefault()
    // The rail has no room to unfold; its flyout already lists the sections.
    if (props.collapsed && !props.mobileMode) return
    if (isOpen(item)) openIds.delete(item.id)
    else openIds.add(item.id)
    return
  }
  hideFloating()
  navigate(event)
  // In the drawer, stay open so the sections that just unfolded can be picked.
  if (!props.mobileMode) emit('navigate')
}

function onChildClick(event, navigate, child) {
  hideFloating()
  navigate(event)
  // Modified clicks (new tab) are left to the browser and are not prevented.
  if (!event.defaultPrevented) return
  sectionNav.requestSection(child.id)
  emit('navigate')
}

/* ---- Floating tooltip / flyout for the collapsed rail --------------------- */

const sbEl = ref(null)
const floating = reactive({ item: null, top: 0, offset: 0 })
let hideTimer = 0

const floatingStyle = computed(() => ({
  top: `${floating.top}px`,
  insetInlineStart: `${floating.offset}px`,
}))

function showFloating(item, event) {
  if (!props.collapsed || props.mobileMode) return
  window.clearTimeout(hideTimer)

  const rect = event.currentTarget.getBoundingClientRect()
  // The rail sits on the inline-start edge, so its width is the offset in both directions.
  floating.offset = (sbEl.value?.getBoundingClientRect().width ?? 76) + 10

  if (item.children?.length) {
    // Line the menu up with the item while keeping it inside the viewport.
    const estimate = 58 + item.children.length * 40
    floating.top = Math.max(12, Math.min(rect.top - 6, window.innerHeight - estimate - 12))
  } else {
    floating.top = rect.top + rect.height / 2
  }
  floating.item = item
}

// A short grace period lets the pointer travel from the rail into the flyout.
function scheduleHide() {
  window.clearTimeout(hideTimer)
  hideTimer = window.setTimeout(hideFloating, 160)
}

function cancelHide() {
  window.clearTimeout(hideTimer)
}

function hideFloating() {
  window.clearTimeout(hideTimer)
  floating.item = null
}

watch(() => [props.collapsed, props.mobileMode, route.fullPath], hideFloating)

onBeforeUnmount(() => window.clearTimeout(hideTimer))
</script>

<style scoped>
.sb {
  display: flex;
  flex-direction: column;
  height: 100%;
  background: var(--ot-surface);
  border-inline-end: 1px solid var(--ot-border);
  overflow: hidden;
}

/* ---- Head ---------------------------------------------------------------- */

.sb__head {
  display: flex;
  align-items: center;
  gap: var(--ot-s-3);
  flex-shrink: 0;
  padding: 0 14px;
  height: 68px;
  border-bottom: 1px solid var(--ot-border);
}

.sb__brand {
  display: flex;
  align-items: center;
  gap: 11px;
  min-width: 0;
  text-decoration: none;
  color: inherit;
}

.sb__brand-text {
  display: flex;
  flex-direction: column;
  min-width: 0;
  white-space: nowrap;
  transition: opacity 180ms var(--ot-ease);
}

.sb__brand-name {
  font-size: var(--ot-t-base);
  font-weight: 600;
  letter-spacing: var(--ot-track-tight);
  color: var(--ot-text);
}

.sb__brand-role {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
  margin-top: 1px;
}

.sb__close {
  margin-inline-start: auto;
  display: grid;
  place-items: center;
  width: 36px;
  height: 36px;
  flex-shrink: 0;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-2);
  color: var(--ot-text-muted);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.sb__close:hover {
  background: var(--ot-surface-3);
  color: var(--ot-text);
}

/* ---- Nav ------------------------------------------------------------------ */

.sb__nav {
  flex: 1;
  min-height: 0;
  padding: 14px 12px;
  overflow-y: auto;
  overflow-x: hidden;
  overscroll-behavior: contain;
  scrollbar-width: thin;
  scrollbar-color: var(--ot-border-strong) transparent;
}

.sb__nav::-webkit-scrollbar {
  width: 8px;
}

.sb__nav::-webkit-scrollbar-thumb {
  background: var(--ot-border-strong);
  border: 2px solid var(--ot-surface);
  border-radius: var(--ot-r-pill);
}

.sb__nav::-webkit-scrollbar-thumb:hover {
  background: var(--ot-text-faint);
}

/* ---- Tools: find a page, fold every group ------------------------------------ */

.sb__tools {
  display: flex;
  gap: 6px;
  margin-bottom: 12px;
  animation: ot-drop 420ms var(--ot-ease-out) both;
}

.sb__find {
  display: flex;
  align-items: center;
  flex: 1;
  min-width: 0;
  height: 36px;
  border-radius: 11px;
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    background var(--ot-d-base) var(--ot-ease);
}

.sb__find:focus-within {
  background: var(--ot-surface);
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.sb__find > i {
  width: 32px;
  text-align: center;
  font-size: 12px;
  color: var(--ot-text-faint);
}

.sb__find input {
  flex: 1;
  min-width: 0;
  height: 100%;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  outline: none;
}

.sb__find input::-webkit-search-cancel-button {
  display: none;
}

.sb__find-clear,
.sb__fold {
  display: grid;
  place-items: center;
  flex-shrink: 0;
  border: none;
  background: transparent;
  color: var(--ot-text-faint);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.sb__find-clear {
  width: 30px;
  height: 100%;
  font-size: 11px;
}

.sb__fold {
  width: 36px;
  height: 36px;
  border-radius: 11px;
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
  font-size: 14px;
}

.sb__find-clear:hover,
.sb__fold:hover {
  color: var(--ot-text);
}

.sb__fold:hover {
  background: var(--ot-surface-3);
}

.sb__fold:focus-visible,
.sb__find-clear:focus-visible,
.sb__ghead:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Groups ---------------------------------------------------------------------- */

.sb__group {
  border-radius: 14px;
  transition: background var(--ot-d-slow) var(--ot-ease);
  animation: ot-drop 460ms var(--ot-ease-out) both calc(var(--g) * 40ms);
}

.sb__group + .sb__group {
  margin-top: 4px;
}

/* An unfolded group sits on a faint panel of its own colour. */
.sb__group.is-open {
  background: color-mix(in srgb, var(--tone) 5%, transparent);
}

.sb__ghead {
  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  padding: 7px 8px;
  border: none;
  border-radius: 12px;
  background: transparent;
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  transition: background var(--ot-d-fast) var(--ot-ease);
}

.sb__ghead:hover {
  background: color-mix(in srgb, var(--tone) 9%, transparent);
}

.sb__gicon {
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  flex-shrink: 0;
  border-radius: 9px;
  background: color-mix(in srgb, var(--tone) 13%, transparent);
  color: var(--tone);
  font-size: 13px;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.sb__ghead:hover .sb__gicon {
  transform: scale(1.07) rotate(-4deg);
}

.sb__group.has-active .sb__gicon {
  background: linear-gradient(
    140deg,
    color-mix(in srgb, var(--tone) 65%, var(--ot-surface)),
    var(--tone)
  );
  color: var(--ot-on-brand);
  box-shadow: 0 8px 16px -8px var(--tone);
}

.sb__gtitle {
  flex: 1;
  min-width: 0;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  letter-spacing: var(--ot-track-tight);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

/* Folded, a group still says the current page or something new is inside. */
.sb__gicon {
  position: relative;
}

.sb__gactive {
  position: absolute;
  top: -3px;
  inset-inline-end: -3px;
  width: 10px;
  height: 10px;
  border-radius: 50%;
  background: var(--tone);
  border: 2px solid var(--ot-surface);
  animation: sb-badge-pop 420ms var(--ot-ease-spring);
}

.sb__gbadge {
  display: inline-grid;
  place-items: center;
  min-width: 18px;
  height: 18px;
  padding: 0 5px;
  flex-shrink: 0;
  border-radius: var(--ot-r-pill);
  background: var(--ot-danger);
  color: var(--ot-on-brand);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  animation: sb-badge-pop 420ms var(--ot-ease-spring);
}

.sb__gcount {
  display: inline-grid;
  place-items: center;
  min-width: 22px;
  height: 20px;
  padding: 0 6px;
  flex-shrink: 0;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  font-variant-numeric: tabular-nums;
}

.sb__gchev {
  display: grid;
  place-items: center;
  width: 18px;
  flex-shrink: 0;
  font-size: 11px;
  color: var(--ot-text-faint);
  transition: transform var(--ot-d-slow) var(--ot-ease-spring);
}

.sb__group.is-open .sb__gchev {
  transform: rotate(180deg);
  color: var(--tone);
}

/* Height animates via grid rows (0fr → 1fr), so no content height is hard-coded. */
.sb__gbody {
  display: grid;
  grid-template-rows: 0fr;
  transition: grid-template-rows var(--ot-d-slow) var(--ot-ease-out);
}

.sb__group.is-open .sb__gbody {
  grid-template-rows: 1fr;
}

.sb__ginner {
  min-height: 0;
  overflow: hidden;
}

/* The pages of a group hang from a guide line under the group's icon; the
   current page's marker lights up on that line. */
.sb__glist {
  position: relative;
  padding-block: 2px 6px;
  padding-inline: 22px 4px;
}

.sb__glist .sb__link {
  padding: 7px 8px;
}

.sb__glist .sb__icon {
  width: 30px;
  height: 30px;
}

.sb__glist .sb__marker {
  inset-inline-start: -1px;
  inset-block: 8px;
  width: 3px;
  border-radius: var(--ot-r-pill);
}

.sb__glist::before {
  content: '';
  position: absolute;
  top: 0;
  bottom: 12px;
  inset-inline-start: 21px;
  width: 2px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 18%, transparent);
}

.sb__group.is-open .sb__link {
  animation: ot-drop 360ms var(--ot-ease-out) both calc(var(--i) * 18ms);
}

.sb__link {
  position: relative;
  display: flex;
  align-items: center;
  gap: 11px;
  padding: 8px 10px;
  margin-bottom: 2px;
  border-radius: var(--ot-r-sm);
  color: var(--ot-text-muted);
  text-decoration: none;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  white-space: nowrap;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease);
  animation: ot-drop 420ms var(--ot-ease-out) both calc(var(--i) * 22ms);
}

.sb__link:hover {
  background: var(--ot-surface-2);
  color: var(--ot-text);
}

.sb__link:focus-visible,
.sb__sublink:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.sb__link.is-active {
  background: var(--ot-brand-50);
  color: var(--ot-brand-700);
  font-weight: 600;
}

/* Active rail on the leading edge. */
.sb__marker {
  position: absolute;
  inset-block: 7px;
  inset-inline-start: -12px;
  width: 3px;
  border-radius: 0 3px 3px 0;
  background: linear-gradient(180deg, var(--ot-brand-500), var(--ot-cyan));
  transform: scaleY(0);
  transition: transform var(--ot-d-base) var(--ot-ease-spring);
}

html[dir='rtl'] .sb__marker {
  border-radius: 3px 0 0 3px;
}

html[dir='rtl'] .sb__glist .sb__marker {
  border-radius: var(--ot-r-pill);
}

html[dir='rtl'] .sb.is-collapsed .sb__glist .sb__marker {
  border-radius: 3px 0 0 3px;
}

.sb__link.is-active .sb__marker {
  transform: scaleY(1);
}

.sb__icon {
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  flex-shrink: 0;
  border-radius: 10px;
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
  font-size: 15px;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.sb__link:hover .sb__icon {
  transform: scale(1.07);
  color: var(--ot-brand-600);
}

.sb__link.is-active .sb__icon {
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  color: var(--ot-on-brand);
  box-shadow: var(--ot-shadow-glow-soft);
}

/*
 * A count rides the item it belongs to. The rail collapses to icons, and
 * the label goes with it, so there the count shrinks to a dot on the icon —
 * still visible, and still saying the same thing.
 *
 * position is declared here rather than assumed: the dot is placed against
 * the link, and this rule is what guarantees it has something to be placed
 * against.
 */
.sb__link {
  position: relative;
}

.sb__badge {
  flex: none;
  display: inline-grid;
  place-items: center;
  min-width: 20px;
  height: 20px;
  padding: 0 6px;
  margin-inline-start: auto;
  border-radius: var(--ot-r-pill);
  background: var(--ot-danger);
  color: var(--ot-on-brand);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  font-variant-numeric: tabular-nums;
  animation: sb-badge-pop 420ms var(--ot-ease-spring);
}

@keyframes sb-badge-pop {
  from {
    transform: scale(0.4);
    opacity: 0;
  }
}

.sb.is-collapsed .sb__badge {
  position: absolute;
  inset-block-start: 7px;
  inset-inline-end: 7px;
  min-width: 9px;
  width: 9px;
  height: 9px;
  padding: 0;
  margin: 0;
  border: 2px solid var(--ot-surface);
}

.sb.is-collapsed .sb__badge-text {
  display: none;
}

@media (prefers-reduced-motion: reduce) {
  .sb__badge {
    animation: none;
  }
}

.sb__label {
  min-width: 0;
  overflow: hidden;
  text-overflow: ellipsis;
  transition: opacity 160ms var(--ot-ease);
}

/* ---- Expandable item ------------------------------------------------------- */

.sb__chev {
  display: grid;
  place-items: center;
  width: 22px;
  height: 22px;
  flex-shrink: 0;
  margin-inline-start: auto;
  border-radius: 7px;
  color: var(--ot-text-faint);
  font-size: 11px;
  transition:
    transform var(--ot-d-slow) var(--ot-ease-spring),
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease);
}

.sb__link:hover .sb__chev {
  background: var(--ot-surface-3);
  color: var(--ot-text);
}

.sb__tree.is-open .sb__chev {
  transform: rotate(180deg);
  color: var(--ot-brand-600);
}

/* Height animates via grid rows (0fr → 1fr), so no content height is hard-coded. */
.sb__sub {
  display: grid;
  grid-template-rows: 0fr;
  transition: grid-template-rows var(--ot-d-slow) var(--ot-ease-out);
}

.sb__tree.is-open .sb__sub {
  grid-template-rows: 1fr;
}

.sb__sub-inner {
  min-height: 0;
  overflow: hidden;
}

/* Sub-links line up with the parent's label; a guide line runs down from
   the centre of the parent's icon. */
.sb__sub-list {
  position: relative;
  padding-block: 2px 8px;
  padding-inline-start: 43px;
}

.sb__guide {
  position: absolute;
  top: 2px;
  bottom: 10px;
  inset-inline-start: 25px;
  width: 2px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-border);
}

.sb__subdot {
  position: absolute;
  top: 15px;
  inset-inline-start: 22px;
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: linear-gradient(140deg, var(--ot-brand-400), var(--ot-brand-700));
  box-shadow:
    0 0 0 3px color-mix(in srgb, var(--ot-brand-500) 20%, transparent),
    0 0 10px var(--ot-brand-300);
  opacity: 0;
  transform: translateY(calc(var(--sub-active) * 36px)) scale(0.4);
  transition:
    transform var(--ot-d-slow) var(--ot-ease-spring),
    opacity var(--ot-d-base) var(--ot-ease);
}

.sb__sub-list.has-active .sb__subdot {
  opacity: 1;
  transform: translateY(calc(var(--sub-active) * 36px)) scale(1);
}

.sb__sublink {
  display: flex;
  align-items: center;
  height: 34px;
  margin-bottom: 2px;
  padding-inline: 10px;
  border-radius: 9px;
  color: var(--ot-text-muted);
  font-size: var(--ot-t-sm);
  font-weight: 600;
  text-decoration: none;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  transition:
    background var(--ot-d-base) var(--ot-ease),
    color var(--ot-d-base) var(--ot-ease),
    padding-inline-start var(--ot-d-base) var(--ot-ease-spring);
}

.sb__sublink:hover {
  padding-inline-start: 14px;
  background: var(--ot-surface-2);
  color: var(--ot-text);
}

.sb__sublink.is-active {
  background: color-mix(in srgb, var(--ot-brand-500) 8%, transparent);
  color: var(--ot-brand-700);
  font-weight: 600;
}

.sb__tree.is-open .sb__sublink {
  animation: ot-drop 380ms var(--ot-ease-out) both;
  animation-delay: calc(80ms + var(--c) * 45ms);
}

/* ---- Collapsed ------------------------------------------------------------ */

.sb.is-collapsed .sb__brand-text,
.sb.is-collapsed .sb__label,
.sb.is-collapsed .sb__user-text,
.sb.is-collapsed .sb__logout {
  opacity: 0;
  width: 0;
  overflow: hidden;
  pointer-events: none;
}

/* The rail: no headers, every group unfolded, a hairline between groups. */
.sb.is-collapsed .sb__ghead {
  display: none;
}

.sb.is-collapsed .sb__group,
.sb.is-collapsed .sb__group.is-open {
  background: transparent;
  border-radius: 0;
}

.sb.is-collapsed .sb__group + .sb__group {
  margin-top: 8px;
  padding-top: 8px;
  border-top: 1px solid var(--ot-border);
}

.sb.is-collapsed .sb__gbody {
  grid-template-rows: 1fr;
}

.sb.is-collapsed .sb__glist {
  padding: 0;
}

.sb.is-collapsed .sb__glist::before {
  display: none;
}

.sb.is-collapsed .sb__glist .sb__marker {
  inset-inline-start: -12px;
  border-radius: 0 3px 3px 0;
}

.sb.is-collapsed .sb__head,
.sb.is-collapsed .sb__brand,
.sb.is-collapsed .sb__link,
.sb.is-collapsed .sb__user {
  justify-content: center;
  gap: 0;
  padding-inline: 0;
}

.sb.is-collapsed .sb__chev,
.sb.is-collapsed .sb__sub {
  display: none;
}

.sb__empty {
  margin: 10px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
}

/* ---- Floating layer (teleported to <body>) ----------------------------------- */

.sbf {
  position: fixed;
  z-index: 80;
  transform-origin: left center;
  transition: top 200ms var(--ot-ease-out);
}

html[dir='rtl'] .sbf {
  transform-origin: right center;
}

.sbf--tip {
  transform: translateY(-50%);
  padding: 7px 12px;
  border-radius: var(--ot-r-xs);
  background: var(--ot-text);
  color: var(--ot-on-brand);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
  pointer-events: none;
  box-shadow: var(--ot-shadow-lg);
}

/* Small arrow pointing back at the rail. */
.sbf--tip::before {
  content: '';
  position: absolute;
  top: 50%;
  inset-inline-start: -4px;
  width: 8px;
  height: 8px;
  border-radius: 2px;
  background: inherit;
  transform: translateY(-50%) rotate(45deg);
}

.sbf--menu {
  width: 232px;
  padding: 8px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-xl);
}

.sbf__title {
  display: block;
  padding: 6px 10px 8px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.sbf__link {
  display: flex;
  align-items: center;
  gap: 10px;
  height: 38px;
  padding: 0 10px;
  border-radius: 10px;
  color: var(--ot-text-muted);
  font-size: var(--ot-t-sm);
  font-weight: 600;
  text-decoration: none;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
  animation: ot-drop 320ms var(--ot-ease-out) both;
  animation-delay: calc(var(--c) * 35ms);
}

.sbf__link i {
  width: 18px;
  text-align: center;
  color: var(--ot-text-faint);
  transition: color var(--ot-d-fast) var(--ot-ease);
}

.sbf__link:hover {
  background: var(--ot-surface-2);
  color: var(--ot-text);
}

.sbf__link:hover i,
.sbf__link.is-active i {
  color: var(--ot-brand-600);
}

.sbf__link.is-active {
  background: color-mix(in srgb, var(--ot-brand-500) 9%, transparent);
  color: var(--ot-brand-700);
  font-weight: 600;
}

.sbf__link:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* `scale` composes with the tooltip's centring transform instead of replacing it. */
.sbf-enter-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    scale var(--ot-d-base) var(--ot-ease-spring);
}

.sbf-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    scale var(--ot-d-fast) var(--ot-ease);
}

.sbf-enter-from,
.sbf-leave-to {
  opacity: 0;
  scale: 0.92;
}

/* ---- Foot ------------------------------------------------------------------ */

.sb__foot {
  flex-shrink: 0;
  padding: 12px;
  border-top: 1px solid var(--ot-border);
}

.sb__user {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 8px;
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
}

.sb__avatar {
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  flex-shrink: 0;
  border-radius: var(--ot-r-sm);
  background: color-mix(in oklab, var(--role, var(--ot-brand-500)) 58%, var(--ot-brand-900));
  color: var(--ot-on-brand);
  font-weight: 600;
  font-size: var(--ot-t-xs);
}

.sb__avatar--img {
  object-fit: cover;
}

.sb__user-text {
  display: flex;
  flex-direction: column;
  min-width: 0;
  flex: 1;
  white-space: nowrap;
  transition: opacity 160ms var(--ot-ease);
}

.sb__user-name {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  overflow: hidden;
  text-overflow: ellipsis;
}

.sb__user-role {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}

.sb__logout {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  flex-shrink: 0;
  border: none;
  border-radius: 8px;
  background: transparent;
  color: var(--ot-text-faint);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.sb__logout:hover {
  background: var(--ot-danger-wash);
  color: var(--ot-danger);
}

@media (prefers-reduced-motion: reduce) {
  .sb__link,
  .sb__marker,
  .sb__icon,
  .sb__sub,
  .sb__sublink,
  .sb__subdot,
  .sbf,
  .sbf__link {
    animation: none;
    transition: none;
  }
}
</style>
