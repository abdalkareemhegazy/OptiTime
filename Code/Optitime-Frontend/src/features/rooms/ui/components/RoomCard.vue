<template>
  <li
    class="rcard"
    :class="[`is-${view.usageState}`, { 'is-off': view.status !== 'available' }]"
    :style="{ '--i': Math.min(index, 14) }"
  >
    <!-- The room drawn as a floor plate with walls, in three dimensions -->
    <span class="rcard__art" aria-hidden="true">
      <span class="rcard__room">
        <span class="rcard__floor"></span>
        <span class="rcard__wall rcard__wall--a"></span>
        <span class="rcard__wall rcard__wall--b"></span>
      </span>
      <i :class="view.typeIcon" class="rcard__icon"></i>
    </span>

    <div class="rcard__head">
      <h3 class="rcard__name">
        <!-- Stretched over the card, so it opens from anywhere. -->
        <button type="button" class="rcard__open" @click="$emit('open')">{{ view.name }}</button>
      </h3>
      <p v-if="view.altName" class="rcard__alt">{{ view.altName }}</p>
      <div class="rcard__tags">
        <span class="tag tag--type">
          <i :class="view.typeIcon" aria-hidden="true"></i>
          {{ t(`${KEY}.types.${view.type}`) }}
        </span>
        <span class="tag tag--seats">
          <i class="bi bi-people" aria-hidden="true"></i>
          {{ t(`${KEY}.card.seats`, { count: format(view.capacity) }) }}
        </span>
        <span class="tag" :class="`tag--${view.status}`">
          <span class="tag__dot" aria-hidden="true"></span>
          {{ t(`${KEY}.status.${view.status}`) }}
        </span>
      </div>
    </div>

    <!-- The week note also says when a room is too small, so it is said once. -->
    <WeekMeter
      class="rcard__week"
      :booked-hours="view.bookedHours"
      :free-hours="view.freeHours"
      :hours-per-week="view.openHoursPerWeek"
      :largest-section="view.largestSection"
      :percent="view.percent"
      :state="view.usageState"
    />

    <div class="rcard__kit">
      <template v-if="view.resources.length">
        <span v-for="item in shownResources" :key="item.id" class="kit" :title="item.type">
          <i class="bi bi-box-seam" aria-hidden="true"></i>
          {{ item.name }}
        </span>
        <span v-if="hiddenResources > 0" class="kit kit--more">
          {{ t(`${KEY}.card.moreKit`, { count: hiddenResources }) }}
        </span>
      </template>
      <span v-else class="rcard__none">{{ t(`${KEY}.card.noKit`) }}</span>
    </div>

    <p v-if="view.location" class="rcard__where">
      <i class="bi bi-geo-alt" aria-hidden="true"></i>
      {{ view.location }}
    </p>

    <div class="rcard__actions">
      <button
        v-if="canDelete"
        type="button"
        class="rcard__act rcard__act--danger"
        :class="{ 'is-blocked': view.sessions > 0 }"
        :aria-label="deleteLabel"
        :title="deleteLabel"
        @click="$emit('delete')"
      >
        <i class="bi bi-trash3" aria-hidden="true"></i>
      </button>
    </div>
  </li>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import WeekMeter from '@/features/rooms/ui/components/WeekMeter.vue'

const KEY = 'pages.roomsManagement'
/** Beyond this the kit list stops being a glance and starts being a list. */
const KIT_SHOWN = 3

const props = defineProps({
  view: { type: Object, required: true },
  index: { type: Number, default: 0 },
  canDelete: { type: Boolean, default: false },
})

defineEmits(['open', 'delete'])

const { t, locale } = useI18n()

function format(value) {
  return new Intl.NumberFormat(locale.value === 'ar' ? 'ar-EG-u-nu-latn' : 'en-US').format(
    Number(value) || 0,
  )
}

const shownResources = computed(() => props.view.resources.slice(0, KIT_SHOWN))
const hiddenResources = computed(() => Math.max(0, props.view.resources.length - KIT_SHOWN))

const deleteLabel = computed(() =>
  props.view.sessions > 0 ? t(`${KEY}.card.deleteInUse`) : t(`${KEY}.actions.delete`),
)
</script>

<style scoped>
.rcard {
  --tone: var(--ot-brand-500);
  position: relative;
  display: grid;
  grid-template-columns: 58px minmax(0, 1fr);
  /* Only rows that always render: an empty named row would still add a gap. */
  grid-template-areas:
    'art head'
    'week week'
    'kit kit'
    'where where';
  gap: 12px 14px;
  padding: 16px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
  animation: card-in 480ms var(--ot-ease-out) backwards;
  animation-delay: calc(var(--i) * 40ms);
}

@keyframes card-in {
  from {
    opacity: 0;
    transform: translateY(10px);
  }
}

.rcard:hover {
  border-color: color-mix(in srgb, var(--tone) 40%, var(--ot-border));
  box-shadow: var(--ot-shadow-md);
  transform: translateY(-2px);
}

.rcard.is-busy {
  --tone: var(--ot-amber);
}

.rcard.is-open {
  --tone: var(--ot-emerald);
}

.rcard.is-empty {
  --tone: var(--ot-cyan);
}

.rcard.is-offline {
  --tone: var(--ot-text-faint);
}

/* A room nothing fits in is a hole in the timetable, not a spare space. */
.rcard.is-tooSmall {
  --tone: var(--ot-danger);
  border-color: color-mix(in srgb, var(--ot-danger) 32%, transparent);
}

.rcard.is-off {
  background: var(--ot-surface-2);
}

/* ---- The room, in three dimensions ---------------------------------------------- */

.rcard__art {
  grid-area: art;
  position: relative;
  display: grid;
  place-items: center;
  width: 58px;
  height: 58px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--tone) 10%, var(--ot-surface-2));
  perspective: 260px;
  overflow: hidden;
}

.rcard__room {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
  transform-style: preserve-3d;
  transform: rotateX(58deg) rotateZ(-40deg) scale(0.62);
  transition: transform var(--ot-d-slow) var(--ot-ease-spring);
}

.rcard:hover .rcard__room {
  transform: rotateX(58deg) rotateZ(-28deg) scale(0.66);
}

.rcard__floor {
  position: absolute;
  width: 46px;
  height: 46px;
  border-radius: 5px;
  background: color-mix(in srgb, var(--tone) 68%, #fff);
}

.rcard__wall {
  position: absolute;
  width: 46px;
  height: 16px;
  border-radius: 3px;
}

.rcard__wall--a {
  background: var(--tone);
  transform: rotateX(-90deg) translateZ(23px) translateY(-8px);
}

.rcard__wall--b {
  background: color-mix(in srgb, var(--tone) 88%, #000);
  transform: rotateY(90deg) translateZ(23px) translateY(-8px);
}

.rcard__icon {
  position: relative;
  z-index: 1;
  font-size: 18px;
  color: color-mix(in srgb, var(--tone) 84%, #000);
  filter: drop-shadow(0 1px 2px rgba(255, 255, 255, 0.75));
}

/* ---- Head ------------------------------------------------------------------------ */

.rcard__head {
  grid-area: head;
  min-width: 0;
}

.rcard__name {
  margin: 0;
  min-width: 0;
  font-size: var(--ot-t-sm);
}

.rcard__open {
  max-width: 100%;
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  font-weight: 800;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  overflow-wrap: anywhere;
}

.rcard__open::after {
  content: '';
  position: absolute;
  inset: 0;
  z-index: 1;
  border-radius: inherit;
}

.rcard__open:focus-visible {
  outline: none;
  text-decoration: underline;
}

.rcard__alt {
  margin: 1px 0 0;
  font-size: 0.68rem;
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.rcard__tags {
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
  margin-top: 6px;
}

.tag {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  height: 21px;
  padding: 0 8px;
  border-radius: var(--ot-r-pill);
  font-size: 0.62rem;
  font-weight: 800;
  white-space: nowrap;
}

.tag i {
  font-size: 9px;
}

.tag--type {
  background: color-mix(in srgb, var(--tone) 12%, transparent);
  color: color-mix(in srgb, var(--tone) 80%, #000);
}

.tag--seats {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.tag__dot {
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: currentColor;
}

.tag--available {
  background: color-mix(in srgb, var(--ot-emerald) 13%, transparent);
  color: #047857;
}

.tag--maintenance {
  background: color-mix(in srgb, var(--ot-amber) 15%, transparent);
  color: #b45309;
}

.tag--unavailable {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

/* ---- Week and kit ------------------------------------------------------------------ */

.rcard__week {
  grid-area: week;
}

.rcard__kit {
  grid-area: kit;
  position: relative;
  z-index: 2;
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
}

.kit {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  max-width: 100%;
  height: 22px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #7c3aed 10%, transparent);
  color: #6d28d9;
  font-size: 0.64rem;
  font-weight: 700;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.kit i {
  font-size: 9px;
}

.kit--more {
  background: transparent;
  color: var(--ot-text-faint);
}

.rcard__none {
  font-size: 0.66rem;
  font-style: italic;
  color: var(--ot-text-faint);
}

.rcard__where {
  grid-area: where;
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: 0.66rem;
  color: var(--ot-text-faint);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.rcard__where i {
  font-size: 10px;
}

/* ---- Actions ---------------------------------------------------------------------- */

.rcard__actions {
  position: absolute;
  z-index: 2;
  inset-block-start: 10px;
  inset-inline-end: 10px;
  display: flex;
  gap: 4px;
}

.rcard__act {
  display: grid;
  place-items: center;
  width: 28px;
  height: 28px;
  border: none;
  border-radius: 8px;
  background: transparent;
  color: var(--ot-text-faint);
  font-size: 12px;
  cursor: pointer;
  opacity: 0;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    opacity var(--ot-d-fast) var(--ot-ease);
}

.rcard:hover .rcard__act,
.rcard__act:focus-visible {
  opacity: 1;
}

/* Touch screens have no hover, so the action must never hide there. */
@media (hover: none) {
  .rcard__act {
    opacity: 1;
  }
}

.rcard__act--danger:hover {
  background: color-mix(in srgb, var(--ot-danger) 12%, transparent);
  color: #be123c;
}

.rcard__act.is-blocked {
  opacity: 0.4;
}

.rcard:hover .rcard__act.is-blocked {
  opacity: 0.55;
}

.rcard__act:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

@media (prefers-reduced-motion: reduce) {
  .rcard,
  .rcard__room {
    animation: none;
    transition: none;
  }
}
</style>
