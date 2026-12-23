<template>
  <Teleport to="body">
    <transition name="drawer" @after-enter="focusFirst" @after-leave="restoreFocus">
      <div v-if="feed.open" class="cs" @keydown.esc.stop="feed.close()" @keydown.tab="trapTab">
        <div class="cs__scrim" aria-hidden="true" @click="feed.close()"></div>

        <aside
          ref="panelEl"
          class="cs__panel"
          role="dialog"
          aria-modal="true"
          :aria-labelledby="titleId"
          tabindex="-1"
        >
          <header class="cs__head">
            <span class="cs__orb" aria-hidden="true"></span>
            <div class="cs__head-row">
              <span class="cs__badge" aria-hidden="true"><i class="bi bi-calendar2-plus"></i></span>
              <div class="cs__titles">
                <p class="cs__eyebrow">{{ t(`${KEY}.eyebrow`) }}</p>
                <h2 :id="titleId" class="cs__title">{{ t(`${KEY}.title`) }}</h2>
              </div>
              <button
                type="button"
                class="cs__close"
                :aria-label="t(`${KEY}.close`)"
                @click="feed.close()"
              >
                <i class="bi bi-x-lg" aria-hidden="true"></i>
              </button>
            </div>
          </header>

          <div class="cs__body">
            <label v-if="hasLectures" class="toggle">
              <span class="toggle__text">
                {{ t(`${KEY}.withLectures`) }}
                <small>{{ t(`${KEY}.withLecturesHint`) }}</small>
              </span>
              <SettingsSwitch
                :label="t(`${KEY}.withLectures`)"
                :model-value="feed.withLectures"
                @update:model-value="feed.setWithLectures($event)"
              />
            </label>

            <!-- Once, as a file -->
            <section class="cs__card">
              <span class="cs__card-icon" aria-hidden="true"><i class="bi bi-download"></i></span>
              <div class="cs__card-text">
                <strong>{{ t(`${KEY}.fileTitle`) }}</strong>
                <small>{{ t(`${KEY}.fileHint`) }}</small>
              </div>
              <AppButton icon="bi bi-download" :loading="feed.downloading" @click="feed.download()">
                {{ t(`${KEY}.download`) }}
              </AppButton>
            </section>

            <!-- Kept up to date, as an address -->
            <section class="cs__card cs__card--live">
              <span class="cs__card-icon" aria-hidden="true"
                ><i class="bi bi-arrow-repeat"></i
              ></span>
              <div class="cs__card-text">
                <strong>{{ t(`${KEY}.linkTitle`) }}</strong>
                <small>{{ t(`${KEY}.linkHint`) }}</small>
              </div>
            </section>

            <div v-if="feed.loading" class="cs__skel" aria-hidden="true"></div>

            <template v-else>
              <!-- Just made: shown this once -->
              <transition name="form">
                <div v-if="feed.url" class="cs__url">
                  <p class="cs__warn">
                    <i class="bi bi-shield-exclamation" aria-hidden="true"></i>
                    {{ t(`${KEY}.onceWarning`) }}
                  </p>
                  <div class="cs__url-row">
                    <input
                      class="cs__url-input"
                      dir="ltr"
                      readonly
                      :value="feed.url"
                      :aria-label="t(`${KEY}.linkTitle`)"
                      @focus="$event.target.select()"
                    />
                    <button type="button" class="cs__copy" @click="feed.copy()">
                      <i
                        :class="feed.copied ? 'bi bi-check2' : 'bi bi-copy'"
                        aria-hidden="true"
                      ></i>
                      {{ feed.copied ? t(`${KEY}.copied`) : t(`${KEY}.copy`) }}
                    </button>
                  </div>
                  <div class="cs__apps">
                    <a class="cs__app" :href="feed.webcal">
                      <i class="bi bi-apple" aria-hidden="true"></i>
                      {{ t(`${KEY}.appleOutlook`) }}
                    </a>
                    <a class="cs__app" :href="feed.google" rel="noopener" target="_blank">
                      <i class="bi bi-google" aria-hidden="true"></i>
                      {{ t(`${KEY}.google`) }}
                    </a>
                  </div>
                </div>
              </transition>

              <div v-if="feed.feed && !feed.url" class="cs__status">
                <i class="bi bi-link-45deg" aria-hidden="true"></i>
                <span>
                  {{ t(`${KEY}.active`, { prefix: feed.feed.prefix }) }}
                  <small>
                    {{
                      feed.feed.last_used_at
                        ? t(`${KEY}.lastUsed`, { at: sayMoment(feed.feed.last_used_at, locale) })
                        : t(`${KEY}.neverUsed`)
                    }}
                  </small>
                </span>
              </div>

              <div class="cs__actions">
                <AppButton
                  :icon="feed.feed ? 'bi bi-arrow-clockwise' : 'bi bi-link-45deg'"
                  :loading="feed.busy && !feed.confirmingDelete"
                  variant="primary"
                  @click="feed.create()"
                >
                  {{ feed.feed ? t(`${KEY}.replace`) : t(`${KEY}.create`) }}
                </AppButton>
                <template v-if="feed.feed">
                  <AppButton
                    icon="bi bi-trash3"
                    :variant="feed.confirmingDelete ? 'danger' : 'quiet'"
                    @click="feed.remove()"
                  >
                    {{ feed.confirmingDelete ? t(`${KEY}.confirmDelete`) : t(`${KEY}.delete`) }}
                  </AppButton>
                  <AppButton
                    v-if="feed.confirmingDelete"
                    variant="quiet"
                    @click="feed.cancelDelete()"
                  >
                    {{ t(`${KEY}.keep`) }}
                  </AppButton>
                </template>
              </div>
              <p v-if="feed.feed" class="cs__hint">{{ t(`${KEY}.replaceHint`) }}</p>
            </template>
          </div>
        </aside>
      </div>
    </transition>
  </Teleport>
</template>

<script setup>
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import SettingsSwitch from '@/features/user-settings/ui/components/SettingsSwitch.vue'
import { sayMoment } from '@/features/semesters/lib/windows'
import { usePanelFocus } from '@/lib/usePanelFocus'

const KEY = 'pages.academicCalendar.subscribe'

const props = defineProps({
  /** The reactive object returned by useCalendarFeed. */
  feed: { type: Object, required: true },
  hasLectures: { type: Boolean, default: false },
})

const { t, locale } = useI18n()
const titleId = `cs-${Math.random().toString(36).slice(2, 8)}`
const panelEl = ref(null)
const { focusFirst, restoreFocus, trapTab } = usePanelFocus(panelEl, () => props.feed.open)
</script>

<style scoped>
.cs {
  position: fixed;
  inset: 0;
  z-index: 1200;
  display: flex;
  justify-content: flex-end;
}

.cs__scrim {
  position: absolute;
  inset: 0;
  background: color-mix(in srgb, #0f172a 40%, transparent);
  backdrop-filter: blur(3px);
}

.cs__panel {
  position: relative;
  display: flex;
  flex-direction: column;
  width: min(480px, 100%);
  height: 100%;
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xl);
  outline: none;
}

.cs__head {
  position: relative;
  flex: none;
  padding: 20px 20px 16px;
  overflow: hidden;
  background: linear-gradient(135deg, #f0fdfa, #ccfbf1 55%, #99f6e4);
  border-bottom: 1px solid var(--ot-border-soft);
}

.cs__orb {
  position: absolute;
  inset-block-start: -80px;
  inset-inline-end: -40px;
  width: 220px;
  height: 220px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(13, 148, 136, 0.26), transparent 68%);
  filter: blur(6px);
  animation: ot-drift 11s var(--ot-ease-in-out) infinite;
  pointer-events: none;
}

.cs__head-row {
  position: relative;
  display: flex;
  align-items: flex-start;
  gap: 12px;
}

.cs__badge {
  flex: none;
  display: grid;
  place-items: center;
  width: 44px;
  height: 44px;
  border-radius: var(--ot-r-md);
  background: linear-gradient(145deg, #5eead4, #0f766e);
  box-shadow: 0 8px 18px rgba(15, 118, 110, 0.28);
  color: #fff;
  font-size: 18px;
}

.cs__titles {
  flex: 1;
  min-width: 0;
}

.cs__eyebrow {
  margin: 0 0 2px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  color: #0f766e;
}

.cs__title {
  margin: 0;
  font-size: var(--ot-t-lg);
  font-weight: 700;
  color: #042f2e;
}

.cs__close {
  flex: none;
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border: none;
  border-radius: 9px;
  background: color-mix(in srgb, #fff 65%, transparent);
  color: #115e59;
  cursor: pointer;
  transition: transform var(--ot-d-fast) var(--ot-ease-spring);
}

.cs__close:hover {
  transform: rotate(90deg);
}

.cs__close:focus-visible,
.cs__copy:focus-visible,
.cs__app:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.cs__body {
  flex: 1;
  min-height: 0;
  overflow-y: auto;
  display: grid;
  grid-auto-rows: max-content;
  gap: 12px;
  padding: 16px 20px 22px;
}

.toggle {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  padding: 10px 12px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  cursor: pointer;
}

.toggle__text {
  display: grid;
  gap: 2px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
}

.toggle__text small {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

.cs__card {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  padding: 12px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
}

.cs__card--live {
  border-color: color-mix(in srgb, #0d9488 30%, var(--ot-border-soft));
  background: color-mix(in srgb, #0d9488 4%, var(--ot-surface));
}

.cs__card-icon {
  flex: none;
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border-radius: 10px;
  background: color-mix(in srgb, #0d9488 13%, transparent);
  color: #0f766e;
  font-size: 15px;
}

.cs__card-text {
  flex: 1 1 200px;
  display: grid;
  gap: 2px;
  min-width: 0;
}

.cs__card-text strong {
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.cs__card-text small {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

.cs__skel {
  height: 56px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-3);
  animation: fade 1.2s var(--ot-ease-in-out) infinite alternate;
}

@keyframes fade {
  to {
    opacity: 0.45;
  }
}

.cs__url {
  display: grid;
  gap: 8px;
  padding: 12px;
  border: 1.5px solid color-mix(in srgb, #0d9488 40%, transparent);
  border-radius: var(--ot-r-lg);
  background: color-mix(in srgb, #0d9488 5%, var(--ot-surface));
}

.cs__warn {
  display: flex;
  align-items: flex-start;
  gap: 7px;
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #92400e;
  line-height: var(--ot-lh-snug);
}

.cs__warn i {
  margin-top: 2px;
}

.cs__url-row {
  display: flex;
  gap: 6px;
}

.cs__url-input {
  flex: 1;
  min-width: 0;
  min-height: 36px;
  padding: 6px 10px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  color: var(--ot-text);
  font-family: ui-monospace, 'SFMono-Regular', Menlo, monospace;
  font-size: var(--ot-t-2xs);
}

.cs__copy {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  padding: 0 12px;
  border: none;
  border-radius: var(--ot-r-md);
  background: #0f766e;
  color: #fff;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  cursor: pointer;
}

.cs__apps {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}

.cs__app {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  padding: 6px 12px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  text-decoration: none;
}

.cs__app:hover {
  border-color: #0d9488;
}

.cs__status {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, #059669 10%, transparent);
  color: #065f46;
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.cs__status span {
  display: grid;
  gap: 2px;
}

.cs__status small {
  font-weight: 600;
  color: #047857;
}

.cs__actions {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.cs__hint {
  margin: 0;
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-muted);
  line-height: var(--ot-lh-snug);
}

@media (max-width: 560px) {
  .cs__head {
    padding: 16px 14px 14px;
  }

  .cs__body {
    padding: 14px 14px 18px;
  }

  .cs__url-row {
    flex-wrap: wrap;
  }

  .cs__copy {
    min-height: 34px;
  }
}

.drawer-enter-active .cs__panel,
.drawer-leave-active .cs__panel {
  transition: transform var(--ot-d-base) var(--ot-ease-out);
}

.drawer-enter-active .cs__scrim,
.drawer-leave-active .cs__scrim {
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.drawer-enter-from .cs__panel,
.drawer-leave-to .cs__panel {
  transform: translateX(100%);
}

html[dir='rtl'] .drawer-enter-from .cs__panel,
html[dir='rtl'] .drawer-leave-to .cs__panel {
  transform: translateX(-100%);
}

.drawer-enter-from .cs__scrim,
.drawer-leave-to .cs__scrim {
  opacity: 0;
}

.form-enter-active,
.form-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease);
}

.form-enter-from,
.form-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

@media (prefers-reduced-motion: reduce) {
  .cs__orb,
  .cs__skel {
    animation: none;
  }
}
</style>
