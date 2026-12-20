<template>
  <li
    class="urow"
    :class="{ 'is-off': !view.isActive, 'is-self': view.isSelf }"
    :style="{ '--tone': view.roleColor, '--i': Math.min(index, 14) }"
  >
    <UserAvatar
      :active="view.isActive"
      :avatar="view.avatar"
      :color="view.roleColor"
      :initials="view.initials"
      show-status
    />

    <div class="urow__identity">
      <p class="urow__name">
        <!-- Stretched over the row, so it opens from anywhere. -->
        <button type="button" class="urow__open" @click="$emit('open')">{{ view.name }}</button>
        <span v-if="view.isSelf" class="urow__you">{{ t(`${KEY}.row.you`) }}</span>
        <span v-if="view.isProtected" class="urow__locked" :title="t(`${KEY}.row.protectedHint`)">
          <i class="bi bi-shield-lock-fill" aria-hidden="true"></i>
          {{ t(`${KEY}.row.protected`) }}
        </span>
      </p>
      <span class="urow__meta">
        <code v-if="view.user.employeeNumber" class="urow__number" dir="ltr">{{
          view.user.employeeNumber
        }}</code>
        <a class="urow__email" :href="`mailto:${view.email}`" dir="ltr" @click.stop>{{
          view.email
        }}</a>
      </span>
    </div>

    <div class="urow__role">
      <span class="chip" :title="view.roleActive ? undefined : t(`${KEY}.row.roleOff`)">
        <i :class="view.roleIcon" aria-hidden="true"></i>
        {{ view.roleName }}
      </span>
      <span
        v-if="view.extraRoles.length"
        class="urow__more"
        :title="view.extraRoles.join('، ')"
        :aria-label="t(`${KEY}.row.moreRoles`, { count: view.extraRoles.length })"
      >
        +{{ view.extraRoles.length }}
      </span>
      <span v-if="!view.roleActive" class="urow__warn" :title="t(`${KEY}.row.roleOff`)">
        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
      </span>
    </div>

    <div class="urow__place">
      <span v-if="view.departmentName" class="urow__place-main">{{ view.departmentName }}</span>
      <span v-else class="urow__place-main urow__place-main--empty">{{
        t(`${KEY}.row.noDepartment`)
      }}</span>
      <span v-if="view.facultyName" class="urow__place-sub">{{ view.facultyName }}</span>
      <span v-if="view.unitCode" class="urow__place-sub urow__unit" :title="view.unitName">
        <i class="bi bi-diagram-3" aria-hidden="true"></i>
        {{ view.unitName }}
      </span>
    </div>

    <div class="urow__seen">
      <span class="urow__seen-label">{{ t(`${KEY}.row.lastSeen`) }}</span>
      <span class="urow__seen-value" :class="{ 'is-never': !view.lastLoginAt }">{{
        lastSeen
      }}</span>
    </div>

    <div class="urow__status">
      <span class="state" :class="`is-${statusKey}`">
        <span class="state__dot" aria-hidden="true"></span>
        {{ t(`${KEY}.status.${statusKey}`) }}
      </span>
      <span v-if="view.twoFactor" class="urow__badge" :title="t(`${KEY}.row.twoFactor`)">
        <i class="bi bi-shield-fill-check" aria-hidden="true"></i>
        <span class="ot-visually-hidden">{{ t(`${KEY}.row.twoFactor`) }}</span>
      </span>
    </div>

    <div class="urow__actions">
      <button
        v-if="canDelete"
        type="button"
        class="urow__act urow__act--danger"
        :class="{ 'is-blocked': blocked }"
        :aria-label="deleteLabel"
        :title="deleteLabel"
        @click="$emit('delete')"
      >
        <i class="bi bi-trash3" aria-hidden="true"></i>
      </button>
      <i class="bi bi-chevron-left urow__go" aria-hidden="true"></i>
    </div>
  </li>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { lastSeenLabel } from '@/features/users/lib/userDirectory'
import UserAvatar from '@/features/users/ui/components/UserAvatar.vue'

const KEY = 'pages.usersManagement'

const props = defineProps({
  view: { type: Object, required: true },
  index: { type: Number, default: 0 },
  canDelete: { type: Boolean, default: false },
  /** Refreshed by the page so "2 minutes ago" stays true. */
  now: { type: Number, default: () => Date.now() },
})

defineEmits(['open', 'delete'])

const { t, locale } = useI18n()

/** A lock from wrong passwords shows even while the stored status still says active. */
const statusKey = computed(() => (props.view.isLocked ? 'locked' : props.view.status || 'active'))

const lastSeen = computed(() =>
  lastSeenLabel(props.view.lastLoginAt, { locale: locale.value, t, now: props.now }),
)

// The founding account, your own account, and one that still teaches are all
// refused; the dialog explains which it is.
const blocked = computed(
  () => props.view.isProtected || props.view.isSelf || props.view.teaching > 0,
)
const deleteLabel = computed(() => {
  if (props.view.isProtected) return t(`${KEY}.row.deleteProtected`)
  if (props.view.isSelf) return t(`${KEY}.row.deleteSelf`)
  if (props.view.teaching > 0) return t(`${KEY}.row.deleteTeaching`)
  return t(`${KEY}.actions.delete`)
})
</script>

<style scoped>
.urow {
  position: relative;
  display: grid;
  grid-template-columns:
    auto minmax(180px, 2fr) minmax(120px, 1fr) minmax(120px, 1.2fr) minmax(100px, 0.9fr)
    auto auto;
  align-items: center;
  gap: 14px;
  padding: 12px 22px;
  border-top: 1px solid var(--ot-border-soft);
  transition: background var(--ot-d-fast) var(--ot-ease);
  animation: ot-settle 460ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 28ms);
}

.urow:first-child {
  border-top: none;
}

.urow:hover {
  background: color-mix(in srgb, var(--tone) 5%, var(--ot-surface));
}

.urow.is-self {
  background: color-mix(in srgb, var(--ot-brand-500) 4%, transparent);
}

.urow.is-off {
  color: var(--ot-text-muted);
}

/* ---- Identity ------------------------------------------------------------- */

.urow__identity {
  display: grid;
  gap: 2px;
  min-width: 0;
}

.urow__name {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  min-width: 0;
}

.urow__open {
  max-width: 100%;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  text-align: start;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  cursor: pointer;
}

.urow__open::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 1;
}

.urow__open:focus-visible {
  outline: none;
  text-decoration: underline;
}

.urow.is-off .urow__open {
  color: var(--ot-text-muted);
}

.urow__you {
  flex-shrink: 0;
  padding: 1px 8px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-brand-500) 13%, transparent);
  color: var(--ot-brand-700);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.urow__meta {
  display: flex;
  align-items: center;
  gap: 8px;
  min-width: 0;
}

.urow__number {
  flex-shrink: 0;
  padding: 1px 7px;
  border-radius: 6px;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.urow__email {
  position: relative;
  z-index: 2;
  justify-self: start;
  max-width: 100%;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  text-decoration: none;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.urow__email:hover {
  color: var(--ot-brand-600);
  text-decoration: underline;
}

/* ---- Role, place, last seen ------------------------------------------------- */

.urow__role {
  display: flex;
  align-items: center;
  gap: 6px;
  min-width: 0;
}

.chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  max-width: 100%;
  height: 26px;
  padding: 0 10px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--tone) 12%, transparent);
  color: color-mix(in srgb, var(--tone) 82%, #000);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.chip i {
  font-size: 11px;
}

.urow__warn {
  color: var(--ot-amber);
  font-size: 12px;
}

.urow__place {
  display: grid;
  gap: 1px;
  min-width: 0;
}

.urow__place-main {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.urow__place-main--empty {
  color: var(--ot-text-faint);
  font-weight: 600;
  font-style: italic;
}

.urow__place-sub {
  font-size: var(--ot-t-xs);
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.urow__seen {
  display: grid;
  gap: 1px;
  min-width: 0;
}

.urow__seen-label {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  letter-spacing: var(--ot-track-wide);
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.urow__seen-value {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  white-space: nowrap;
}

.urow__seen-value.is-never {
  color: var(--ot-text-faint);
  font-style: italic;
}

/* ---- Status and actions ------------------------------------------------------ */

.state {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
}

.state__dot {
  width: 8px;
  height: 8px;
  border-radius: 50%;
  background: var(--ot-text-faint);
}

.state.is-active {
  color: #047857;
}

.state.is-active .state__dot {
  background: var(--ot-emerald);
  box-shadow: 0 0 0 3px color-mix(in srgb, var(--ot-emerald) 22%, transparent);
}

.state.is-inactive {
  color: var(--ot-text-muted);
}

.state.is-suspended {
  color: color-mix(in srgb, var(--ot-warning) 60%, #7c2d12);
}

.state.is-suspended .state__dot {
  background: var(--ot-warning);
}

.state.is-locked {
  color: #be123c;
}

.state.is-locked .state__dot {
  background: var(--ot-danger);
  animation: ot-blink 1.6s var(--ot-ease) infinite;
}

.state.is-pending_activation {
  color: color-mix(in srgb, var(--ot-cyan) 70%, #0c4a6e);
}

.state.is-pending_activation .state__dot {
  background: var(--ot-cyan);
}

.urow__status {
  display: flex;
  align-items: center;
  gap: 8px;
}

.urow__badge {
  display: grid;
  place-items: center;
  width: 22px;
  height: 22px;
  border-radius: 50%;
  background: color-mix(in srgb, var(--ot-emerald) 14%, transparent);
  color: #047857;
  font-size: 11px;
}

.urow__more {
  display: inline-grid;
  place-items: center;
  min-width: 26px;
  height: 22px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  border: 1px solid var(--ot-border);
  color: var(--ot-text-muted);
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

@media (prefers-reduced-motion: reduce) {
  .state.is-locked .state__dot {
    animation: none;
  }
}

.urow__actions {
  position: relative;
  z-index: 2;
  display: flex;
  align-items: center;
  gap: 4px;
}

.urow__act {
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border: none;
  border-radius: 9px;
  background: transparent;
  color: var(--ot-text-faint);
  font-size: 13px;
  cursor: pointer;
  opacity: 0;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    opacity var(--ot-d-fast) var(--ot-ease);
}

.urow:hover .urow__act,
.urow__act:focus-visible {
  opacity: 1;
}

.urow__act--danger:hover {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.urow__locked {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 8px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-brand-500) 14%, transparent);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-brand-700);
  white-space: nowrap;
}

.urow__locked i {
  font-size: 9px;
}

.urow__act.is-blocked {
  opacity: 0.4;
}

.urow:hover .urow__act.is-blocked {
  opacity: 0.55;
}

.urow__act:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.urow__go {
  color: var(--ot-text-faint);
  font-size: 12px;
  opacity: 0;
  transform: translateX(4px);
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

html[dir='ltr'] .urow__go {
  transform: translateX(-4px) scaleX(-1);
}

.urow:hover .urow__go {
  opacity: 1;
  transform: none;
}

html[dir='ltr'] .urow:hover .urow__go {
  transform: scaleX(-1);
}

/* ---- Narrow screens: the row folds into two lines ------------------------------ */

@media (max-width: 1080px) {
  .urow {
    grid-template-columns: auto minmax(0, 1fr) auto;
    grid-template-areas:
      'avatar identity actions'
      '. meta meta';
    gap: 10px 14px;
  }

  .urow > :first-child {
    grid-area: avatar;
  }

  .urow__identity {
    grid-area: identity;
  }

  .urow__actions {
    grid-area: actions;
  }

  .urow__role,
  .urow__place,
  .urow__seen,
  .urow__status {
    grid-area: meta;
  }

  .urow__role,
  .urow__status {
    display: flex;
    align-items: center;
  }

  .urow__place,
  .urow__seen {
    display: none;
  }

  .urow__status {
    justify-self: start;
  }

  .urow__act,
  .urow__go {
    opacity: 1;
  }
}
</style>
