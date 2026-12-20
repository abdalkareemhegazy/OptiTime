<template>
  <div class="shell" :class="{ 'is-collapsed': isCollapsed, 'is-mobile': isMobile }">
    <aside class="shell__sidebar" :class="{ 'is-open': isDrawerOpen }">
      <AppSidebar
        :collapsed="isCollapsed"
        :mobile-mode="isMobile"
        :mobile-open="isDrawerOpen"
        :role-color="roleColor"
        :role-key="roleKey"
        :sections="visibleSections"
        :user-avatar="userAvatar"
        :user-initial="userInitial"
        :user-name="user?.name"
        @close-mobile="closeDrawer"
        @logout="logout"
        @navigate="closeDrawer"
      />
    </aside>

    <div class="shell__main">
      <ImpersonationBanner />
      <MaintenanceBanner />
      <AppTopBar
        :collapsed="isCollapsed"
        :is-mobile="isMobile"
        :page-title="pageTitle"
        :role-color="roleColor"
        :user-avatar="userAvatar"
        :user-initial="userInitial"
        @toggle-sidebar="toggleSidebar"
      />

      <main class="shell__page">
        <slot />
      </main>
    </div>

    <GenerationPill v-if="generationSeen" />
    <!-- On a student's birthday, once, as they come in -->
    <BirthdayGreeting v-if="celebrations.isBirthdayToday" />

    <transition name="scrim">
      <button
        v-if="isMobile && isDrawerOpen"
        type="button"
        class="shell__scrim"
        :aria-label="t('nav.sidebar.close')"
        @click="closeDrawer"
      ></button>
    </transition>
  </div>
</template>

<script setup>
/**
 * The frame every signed-in page sits in: the rail, the top bar and the area
 * that scrolls. One for the whole visit (App.vue): moving between pages
 * changes what is inside it, and the frame holds still.
 */
import { computed, defineAsyncComponent } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'
import AppSidebar from '@/components/layout/AppSidebar.vue'
import AppTopBar from '@/components/layout/AppTopBar.vue'
import { useShell } from '@/components/layout/useShell'
import ImpersonationBanner from '@/features/account/ui/components/ImpersonationBanner.vue'
import { useCelebrationsStore } from '@/features/celebrations/model/celebrations.store'
import MaintenanceBanner from '@/features/system/ui/components/MaintenanceBanner.vue'
import { useOnce } from '@/lib/useOnce'
import { useGenerationStore } from '@/store/generation.store'

// Fetched on the day, and when a timetable is being generated.
const BirthdayGreeting = defineAsyncComponent(
  () => import('@/features/celebrations/ui/BirthdayGreeting.vue'),
)
const GenerationPill = defineAsyncComponent(() => import('@/components/layout/GenerationPill.vue'))

const { t } = useI18n()
const route = useRoute()
const celebrations = useCelebrationsStore()
const generation = useGenerationStore()
const generationSeen = useOnce(() => generation.run.active)
const pageTitle = computed(() => (route.meta.titleKey ? t(route.meta.titleKey) : ''))

const {
  user,
  roleColor,
  roleKey,
  visibleSections,
  userInitial,
  userAvatar,
  isCollapsed,
  isMobile,
  isDrawerOpen,
  toggleSidebar,
  closeDrawer,
  logout,
} = useShell()
</script>

<style scoped>
/**
 * Fixed application frame: the window never scrolls. The sidebar and top bar
 * are pinned to the viewport edges and only .shell__page scrolls, which keeps
 * the chrome anchored and gives the sidebar its own scroll context.
 */
.shell {
  --sb-track: 264px;

  height: 100vh;
  height: 100dvh;
  overflow: hidden;
  background: var(--ot-bg);
}

.shell.is-collapsed {
  --sb-track: 76px;
}

/* The track is the width the rail occupies in the layout, so it is zero once
   the rail becomes a drawer. Fixed overlays read it to centre on the page. */
.shell.is-mobile {
  --sb-track: 0px;
}

/* ---- Sidebar: pinned to the full height of the viewport ------------------ */

.shell__sidebar {
  position: fixed;
  top: 0;
  bottom: 0;
  inset-inline-start: 0;
  width: var(--sb-track);
  z-index: 60;
  transition: width 320ms var(--ot-ease-out);
}

/* ---- Main column: offset by the rail, fills the rest -------------------- */

.shell__main {
  display: flex;
  flex-direction: column;
  height: 100%;
  min-width: 0;
  margin-inline-start: var(--sb-track);
  transition: margin-inline-start 320ms var(--ot-ease-out);
}

.shell__page {
  flex: 1;
  min-height: 0;
  min-width: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
  /* Kept as a variable: what sticks to the top of the page goes up past it. */
  --page-pad: clamp(14px, 1.8vw, 26px);

  padding: var(--page-pad);
  scrollbar-width: thin;
  scrollbar-color: var(--ot-border-strong) transparent;
}

.shell__page::-webkit-scrollbar {
  width: 10px;
}

.shell__page::-webkit-scrollbar-thumb {
  background: var(--ot-border-strong);
  border: 3px solid var(--ot-bg);
  border-radius: var(--ot-r-pill);
}

.shell__page::-webkit-scrollbar-thumb:hover {
  background: var(--ot-text-faint);
}

/* ---- Mobile: rail becomes an off-canvas drawer --------------------------- */

.shell.is-mobile .shell__sidebar {
  width: min(84vw, 296px);
  transform: translateX(-102%);
  transition: transform 300ms var(--ot-ease-out);
}

/* Its shadow comes with it: a closed drawer's fell across the edge of the page. */
.shell.is-mobile .shell__sidebar.is-open {
  box-shadow: var(--ot-shadow-xl);
}

html[dir='rtl'] .shell.is-mobile .shell__sidebar {
  transform: translateX(102%);
}

.shell.is-mobile .shell__sidebar.is-open,
html[dir='rtl'] .shell.is-mobile .shell__sidebar.is-open {
  transform: translateX(0);
}

.shell.is-mobile .shell__main {
  margin-inline-start: 0;
}

.shell__scrim {
  position: fixed;
  inset: 0;
  z-index: 55;
  border: none;
  padding: 0;
  background: var(--ot-scrim);
  backdrop-filter: blur(3px);
  -webkit-backdrop-filter: blur(3px);
  cursor: pointer;
}

.scrim-enter-active,
.scrim-leave-active {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.scrim-enter-from,
.scrim-leave-to {
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .shell__sidebar,
  .shell__main {
    transition: none;
  }
}
</style>
