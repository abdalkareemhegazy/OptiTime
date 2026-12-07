<template>
  <li
    class="rcard"
    :class="[`is-${view.stockState}`, { 'is-problem': view.overDeployed > 0 }]"
    :style="{ '--i': Math.min(index, 14) }"
  >
    <!-- The equipment itself, as a small crate in three dimensions -->
    <span class="rcard__art" aria-hidden="true">
      <span class="rcard__crate">
        <span class="rcard__face rcard__face--top"></span>
        <span class="rcard__face rcard__face--left"></span>
        <span class="rcard__face rcard__face--right"></span>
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
        <span class="tag tag--type">{{ view.type }}</span>
        <span class="tag" :class="`tag--${view.status}`">
          <span class="tag__dot" aria-hidden="true"></span>
          {{ t(`${KEY}.status.${view.status}`) }}
        </span>
      </div>
    </div>

    <StockMeter
      class="rcard__stock"
      :over-deployed="view.overDeployed"
      :quantity="view.quantity"
      :rooms-count="view.roomsCount"
      :spare="view.spare"
      :state="view.stockState"
    />

    <!-- Which rooms hold it: the link the catalogue never showed -->
    <div class="rcard__rooms">
      <template v-if="view.rooms.length">
        <span v-for="room in shownRooms" :key="room.id" class="room" :title="room.location">
          <i class="bi bi-door-closed" aria-hidden="true"></i>
          {{ room.name }}
        </span>
        <span v-if="hiddenRooms > 0" class="room room--more">
          {{ t(`${KEY}.card.moreRooms`, { count: hiddenRooms }) }}
        </span>
      </template>
      <span v-else-if="view.roomsCount > 0" class="rcard__none">
        {{ t(`${KEY}.card.roomsUnnamed`, { count: view.roomsCount }) }}
      </span>
      <span v-else class="rcard__none">{{ t(`${KEY}.card.noRooms`) }}</span>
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
        :class="{ 'is-blocked': view.roomsCount > 0 }"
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
import StockMeter from '@/features/resources/ui/components/StockMeter.vue'

const KEY = 'pages.resourcesManagement'
/** Beyond this, the room list stops being a glance and starts being a list. */
const ROOMS_SHOWN = 4

const props = defineProps({
  view: { type: Object, required: true },
  index: { type: Number, default: 0 },
  canDelete: { type: Boolean, default: false },
})

defineEmits(['open', 'delete'])

const { t } = useI18n()

const shownRooms = computed(() => props.view.rooms.slice(0, ROOMS_SHOWN))
const hiddenRooms = computed(() => Math.max(0, props.view.rooms.length - ROOMS_SHOWN))

const deleteLabel = computed(() =>
  props.view.roomsCount > 0 ? t(`${KEY}.card.deleteInstalled`) : t(`${KEY}.actions.delete`),
)
</script>

<style scoped>
.rcard {
  --tone: var(--ot-violet, #7c3aed);
  position: relative;
  display: grid;
  grid-template-columns: 56px minmax(0, 1fr);
  grid-template-areas:
    'art head'
    'stock stock'
    'rooms rooms'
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

.rcard.is-full {
  --tone: var(--ot-emerald);
}

.rcard.is-idle {
  --tone: var(--ot-cyan);
}

.rcard.is-down {
  --tone: var(--ot-amber);
}

.rcard.is-retired {
  --tone: var(--ot-text-faint);
}

/* The stock and the rooms disagree, which no timetable can resolve. */
.rcard.is-problem {
  --tone: var(--ot-danger);
  border-color: color-mix(in srgb, var(--ot-danger) 35%, transparent);
}

/* ---- The crate, in three dimensions ------------------------------------------- */

.rcard__art {
  grid-area: art;
  position: relative;
  display: grid;
  place-items: center;
  width: 56px;
  height: 56px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--tone) 10%, var(--ot-surface-2));
  perspective: 260px;
}

.rcard__crate {
  position: absolute;
  inset: 0;
  display: grid;
  place-items: center;
  transform-style: preserve-3d;
  transform: rotateX(56deg) rotateZ(-40deg) scale(0.52);
  transition: transform var(--ot-d-slow) var(--ot-ease-spring);
}

.rcard:hover .rcard__crate {
  transform: rotateX(56deg) rotateZ(-28deg) scale(0.56);
}

.rcard__face {
  position: absolute;
  width: 40px;
  height: 40px;
  border-radius: 4px;
}

.rcard__face--top {
  background: color-mix(in srgb, var(--tone) 72%, #fff);
  transform: translateZ(14px);
}

.rcard__face--left {
  background: color-mix(in srgb, var(--tone) 90%, #000);
  transform: rotateY(-90deg) translateZ(20px);
}

.rcard__face--right {
  background: var(--tone);
  transform: rotateX(90deg) translateZ(20px);
}

.rcard__icon {
  position: relative;
  z-index: 1;
  font-size: 19px;
  color: color-mix(in srgb, var(--tone) 84%, #000);
  filter: drop-shadow(0 1px 2px rgba(255, 255, 255, 0.7));
}

/* ---- Head --------------------------------------------------------------------- */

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

.tag--type {
  background: color-mix(in srgb, var(--tone) 12%, transparent);
  color: color-mix(in srgb, var(--tone) 80%, #000);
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

/* ---- Stock and rooms ------------------------------------------------------------ */

.rcard__stock {
  grid-area: stock;
}

.rcard__rooms {
  grid-area: rooms;
  display: flex;
  flex-wrap: wrap;
  gap: 5px;
  position: relative;
  z-index: 2;
}

.room {
  display: inline-flex;
  align-items: center;
  gap: 5px;
  max-width: 100%;
  height: 22px;
  padding: 0 9px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
  font-size: 0.64rem;
  font-weight: 700;
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.room i {
  font-size: 9px;
}

.room--more {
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

/* ---- Actions --------------------------------------------------------------------- */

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
  .rcard__crate {
    animation: none;
    transition: none;
  }
}
</style>
