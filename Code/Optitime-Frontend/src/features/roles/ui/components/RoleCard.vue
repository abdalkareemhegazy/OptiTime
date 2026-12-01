<template>
  <article
    class="rc"
    :class="{ 'is-inactive': !view.role.is_active, 'is-hover': hovering }"
    :style="cardStyle"
    @pointerenter="hovering = true"
    @pointermove="onMove"
    @pointerleave="onLeave"
    @focusin="hovering = true"
    @focusout="hovering = false"
  >
    <span class="rc__glow" aria-hidden="true"></span>
    <span class="rc__glare" aria-hidden="true"></span>

    <header class="rc__head">
      <RoleEmblem
        :color="view.color"
        :icon="view.icon"
        :initials="view.initials"
        :lifted="hovering"
        :muted="!view.role.is_active"
      />
      <div class="rc__titles">
        <h3 class="rc__name">
          <!-- Stretched over the whole card, so the card opens from anywhere. -->
          <button type="button" class="rc__open" @click="$emit('open')">{{ view.name }}</button>
        </h3>
        <p class="rc__alt">{{ view.altName || NBSP }}</p>
      </div>
      <i class="bi bi-arrow-right rc__go" aria-hidden="true"></i>
    </header>

    <div class="rc__tags">
      <span v-if="view.isOwn" class="tag tag--own">
        <i class="bi bi-person-check-fill" aria-hidden="true"></i>
        {{ t(`${KEY}.card.yours`) }}
      </span>
      <span class="tag" :class="view.role.is_system ? 'tag--system' : 'tag--custom'">
        <i :class="view.role.is_system ? 'bi bi-lock-fill' : 'bi bi-stars'" aria-hidden="true"></i>
        {{ view.role.is_system ? t(`${KEY}.card.system`) : t(`${KEY}.card.custom`) }}
      </span>
      <span v-if="!view.role.is_active" class="tag tag--inactive">
        <i class="bi bi-pause-circle-fill" aria-hidden="true"></i>
        {{ t(`${KEY}.card.inactive`) }}
      </span>
    </div>

    <p class="rc__blurb" :class="{ 'is-empty': !view.blurb }">
      {{ view.blurb || t(`${KEY}.card.noDescription`) }}
    </p>

    <div class="rc__access">
      <CoverageRing
        :color="view.color"
        :label="t(`${KEY}.card.coverage`)"
        :ratio="view.coverage.ratio"
        :size="58"
      />
      <div class="rc__access-text">
        <span class="rc__access-label">{{ t(`${KEY}.card.coverage`) }}</span>
        <span class="rc__access-value">
          {{
            t(`${KEY}.card.permissionsOf`, {
              granted: view.coverage.granted,
              total: view.coverage.total,
            })
          }}
        </span>
      </div>
    </div>

    <DomainStrip class="rc__strip" :color="view.color" :domains="view.coverage.domains" />

    <footer class="rc__foot">
      <span class="rc__members">
        <i class="bi bi-people-fill" aria-hidden="true"></i>
        {{ t(`${KEY}.card.members`, { count: formatCount(view.role.users_count) }) }}
      </span>
      <code class="rc__code" dir="ltr">{{ view.role.code }}</code>

      <div class="rc__actions">
        <button
          v-if="canDuplicate"
          type="button"
          class="rc__act"
          :aria-label="t(`${KEY}.card.duplicate`)"
          :title="t(`${KEY}.card.duplicate`)"
          @click="$emit('duplicate')"
        >
          <i class="bi bi-copy" aria-hidden="true"></i>
        </button>
        <button
          v-if="canDelete"
          type="button"
          class="rc__act rc__act--danger"
          :class="{ 'is-blocked': view.deleteBlock }"
          :aria-label="deleteTitle"
          :title="deleteTitle"
          @click="$emit('delete')"
        >
          <i class="bi bi-trash3" aria-hidden="true"></i>
        </button>
      </div>
    </footer>
  </article>
</template>

<script setup>
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import CoverageRing from '@/features/roles/ui/components/CoverageRing.vue'
import DomainStrip from '@/features/roles/ui/components/DomainStrip.vue'
import RoleEmblem from '@/features/roles/ui/components/RoleEmblem.vue'

const KEY = 'pages.rolesManagement'
// Keeps the line when a role has no second name, so every card stays the same height.
const NBSP = String.fromCharCode(0xa0)

const props = defineProps({
  view: { type: Object, required: true },
  index: { type: Number, default: 0 },
  canDuplicate: { type: Boolean, default: false },
  canDelete: { type: Boolean, default: false },
})

defineEmits(['open', 'duplicate', 'delete'])

const { t, locale } = useI18n()

const hovering = ref(false)
const tilt = reactive({ x: 0, y: 0, gx: 50, gy: 0 })

// The tilt follows a mouse; touch screens and reduced motion skip it.
const canTilt =
  typeof window !== 'undefined' &&
  window.matchMedia?.('(hover: hover) and (pointer: fine)').matches &&
  !window.matchMedia?.('(prefers-reduced-motion: reduce)').matches

let frame = 0

function onMove(event) {
  if (!canTilt) return
  const rect = event.currentTarget.getBoundingClientRect()
  const px = (event.clientX - rect.left) / rect.width
  const py = (event.clientY - rect.top) / rect.height
  cancelAnimationFrame(frame)
  frame = requestAnimationFrame(() => {
    tilt.x = (0.5 - py) * 7
    tilt.y = (px - 0.5) * 9
    tilt.gx = px * 100
    tilt.gy = py * 100
  })
}

function onLeave() {
  hovering.value = false
  cancelAnimationFrame(frame)
  Object.assign(tilt, { x: 0, y: 0, gx: 50, gy: 0 })
}

const cardStyle = computed(() => ({
  '--role': props.view.color,
  '--i': Math.min(props.index, 10),
  '--rx': `${tilt.x}deg`,
  '--ry': `${tilt.y}deg`,
  '--gx': `${tilt.gx}%`,
  '--gy': `${tilt.gy}%`,
}))

const deleteTitle = computed(() => {
  if (props.view.deleteBlock === 'system') return t(`${KEY}.card.deleteLockedSystem`)
  if (props.view.deleteBlock === 'members') return t(`${KEY}.card.deleteLockedMembers`)
  return t(`${KEY}.card.delete`)
})

function formatCount(value) {
  return new Intl.NumberFormat(locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-US').format(value)
}
</script>

<style scoped>
.rc {
  position: relative;
  display: flex;
  flex-direction: column;
  gap: 14px;
  min-width: 0;
  padding: 20px 20px 0;
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  border: 1px solid var(--ot-border);
  box-shadow: var(--ot-shadow-sm);
  overflow: hidden;
  isolation: isolate;
  transform: perspective(900px) rotateX(var(--rx)) rotateY(var(--ry));
  transition:
    transform 420ms var(--ot-ease-out),
    box-shadow var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease);
  animation: card-in 640ms var(--ot-ease-out) backwards;
  animation-delay: calc(120ms + var(--i) * 70ms);
}

@keyframes card-in {
  from {
    opacity: 0;
    transform: perspective(900px) translateY(18px) rotateX(8deg);
  }
}

.rc.is-hover {
  border-color: color-mix(in srgb, var(--role) 32%, var(--ot-border));
  box-shadow:
    var(--ot-shadow-lg),
    0 18px 40px -24px color-mix(in srgb, var(--role) 70%, transparent);
  transition:
    transform 120ms linear,
    box-shadow var(--ot-d-base) var(--ot-ease),
    border-color var(--ot-d-base) var(--ot-ease);
}

.rc:focus-within {
  box-shadow:
    var(--ot-shadow-lg),
    0 0 0 4px color-mix(in srgb, var(--role) 18%, transparent);
}

/* The role's colour pools in the top corner and runs along the top edge. */
.rc__glow {
  position: absolute;
  inset: 0;
  z-index: -1;
  background:
    linear-gradient(
        90deg,
        var(--role),
        color-mix(in srgb, var(--role) 25%, transparent) 70%,
        transparent
      )
      top / 100% 3px no-repeat,
    radial-gradient(
      110% 60% at 0% 0%,
      color-mix(in srgb, var(--role) 13%, transparent),
      transparent 62%
    );
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

html[dir='rtl'] .rc__glow {
  background:
    linear-gradient(
        270deg,
        var(--role),
        color-mix(in srgb, var(--role) 25%, transparent) 70%,
        transparent
      )
      top / 100% 3px no-repeat,
    radial-gradient(
      110% 60% at 100% 0%,
      color-mix(in srgb, var(--role) 13%, transparent),
      transparent 62%
    );
}

/* A soft highlight that follows the pointer. */
.rc__glare {
  position: absolute;
  inset: 0;
  z-index: -1;
  background: radial-gradient(
    360px circle at var(--gx) var(--gy),
    color-mix(in srgb, var(--role) 9%, transparent),
    transparent 60%
  );
  opacity: 0;
  transition: opacity var(--ot-d-base) var(--ot-ease);
  pointer-events: none;
}

.rc.is-hover .rc__glare {
  opacity: 1;
}

/* ---- Head ---------------------------------------------------------------- */

.rc__head {
  display: flex;
  align-items: center;
  gap: 14px;
}

.rc__titles {
  flex: 1;
  min-width: 0;
}

.rc__name {
  margin: 0;
  font-size: 1.06rem;
  font-weight: 800;
  letter-spacing: -0.02em;
  line-height: var(--ot-lh-tight);
}

.rc__open {
  display: block;
  max-width: 100%;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  cursor: pointer;
}

.rc__open::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 1;
}

.rc__open:focus-visible {
  outline: none;
}

.rc__alt {
  margin: 3px 0 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.rc__go {
  align-self: flex-start;
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  border-radius: 50%;
  background: color-mix(in srgb, var(--role) 10%, transparent);
  color: var(--role);
  font-size: 14px;
  opacity: 0;
  transform: translateX(-6px);
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

html[dir='rtl'] .rc__go {
  transform: translateX(6px) scaleX(-1);
}

.rc.is-hover .rc__go {
  opacity: 1;
  transform: none;
}

html[dir='rtl'] .rc.is-hover .rc__go {
  transform: scaleX(-1);
}

/* ---- Tags ---------------------------------------------------------------- */

.rc__tags {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  min-height: 24px;
}

.tag {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 24px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  font-size: 0.68rem;
  font-weight: 800;
  letter-spacing: 0.02em;
  white-space: nowrap;
}

.tag i {
  font-size: 10px;
}

.tag--system {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.tag--custom {
  background: color-mix(in srgb, var(--ot-violet) 12%, transparent);
  color: #7e22ce;
}

.tag--own {
  background: color-mix(in srgb, var(--role) 13%, transparent);
  color: color-mix(in srgb, var(--role) 80%, #000);
}

.tag--inactive {
  background: color-mix(in srgb, var(--ot-amber) 20%, transparent);
  color: #92400e;
}

/* ---- Blurb (two lines, always the same height) ------------------------------ */

.rc__blurb {
  display: -webkit-box;
  min-height: calc(2 * 1.55em);
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: 1.55;
  color: var(--ot-text-muted);
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}

.rc__blurb.is-empty {
  color: var(--ot-text-faint);
  font-style: italic;
}

/* ---- Access ------------------------------------------------------------------ */

.rc__access {
  display: flex;
  align-items: center;
  gap: 14px;
  padding-top: 14px;
  border-top: 1px solid var(--ot-border-soft);
}

.rc__access-text {
  display: grid;
  gap: 3px;
  min-width: 0;
}

.rc__access-label {
  font-size: 0.66rem;
  font-weight: 800;
  letter-spacing: 0.1em;
  text-transform: uppercase;
  color: var(--ot-text-faint);
}

.rc__access-value {
  font-size: var(--ot-t-sm);
  font-weight: 700;
  color: var(--ot-text);
}

.rc__strip {
  position: relative;
  z-index: 2;
}

/* ---- Foot ------------------------------------------------------------------- */

.rc__foot {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-top: auto;
  margin-inline: -20px;
  padding: 12px 20px;
  border-top: 1px solid var(--ot-border-soft);
  background: color-mix(in srgb, var(--ot-surface-2) 80%, transparent);
}

.rc__members {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: var(--ot-text-muted);
  white-space: nowrap;
}

.rc__members i {
  color: var(--role);
}

.rc__code {
  padding: 2px 8px;
  border-radius: 6px;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 0.7rem;
  font-weight: 700;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
  min-width: 0;
}

.rc__actions {
  position: relative;
  z-index: 2;
  display: flex;
  gap: 4px;
  margin-inline-start: auto;
}

.rc__act {
  display: grid;
  place-items: center;
  width: 32px;
  height: 32px;
  border: none;
  border-radius: 9px;
  background: transparent;
  color: var(--ot-text-faint);
  font-size: 14px;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.rc__act:hover {
  background: var(--ot-surface-3);
  color: var(--ot-text);
  transform: translateY(-1px);
}

.rc__act--danger:hover {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

/* Still clickable: it opens the explanation of why the role cannot be deleted. */
.rc__act.is-blocked {
  opacity: 0.45;
}

.rc__act.is-blocked:hover {
  opacity: 1;
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.rc__act:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Inactive: the whole card steps back ----------------------------------------- */

.rc.is-inactive .rc__glow {
  opacity: 0.35;
}

.rc.is-inactive .rc__strip,
.rc.is-inactive .rc__access :deep(.ring) {
  filter: grayscale(0.8);
  opacity: 0.7;
}

@media (hover: none) {
  .rc__go {
    display: none;
  }

  .rc__act {
    width: 40px;
    height: 40px;
  }
}
</style>
