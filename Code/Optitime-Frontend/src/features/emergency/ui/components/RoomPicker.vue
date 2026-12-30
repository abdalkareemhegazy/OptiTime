<template>
  <div class="rpk">
    <div class="rpk__tools">
      <label class="rpk__search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input
          v-model="search"
          type="search"
          :aria-label="t(`${KEY}.picker.search`)"
          :disabled="disabled"
          :placeholder="t(`${KEY}.picker.search`)"
        />
      </label>
      <span class="rpk__select">
        <select v-model="buildingId" :aria-label="t(`${KEY}.picker.building`)" :disabled="disabled">
          <option value="">{{ t(`${KEY}.picker.allBuildings`) }}</option>
          <optgroup v-for="campus in campuses" :key="campus.id" :label="localName(campus)">
            <option v-for="building in campus.buildings" :key="building.id" :value="building.id">
              {{ building.code }} — {{ localName(building) }}
            </option>
          </optgroup>
        </select>
        <i class="bi bi-chevron-down" aria-hidden="true"></i>
      </span>
    </div>

    <!-- What is chosen -->
    <div v-if="modelValue.length" class="rpk__chosen">
      <span class="rpk__count">{{
        t(`${KEY}.picker.chosen`, { n: number(modelValue.length, locale) })
      }}</span>
      <button
        v-for="id in modelValue.slice(0, 12)"
        :key="id"
        type="button"
        class="rpk__chip"
        :disabled="disabled"
        :aria-label="t(`${KEY}.picker.remove`, { room: roomById[id]?.code || '' })"
        @click="toggle(id)"
      >
        {{ roomById[id]?.code || '—' }}
        <i class="bi bi-x" aria-hidden="true"></i>
      </button>
      <span v-if="modelValue.length > 12" class="rpk__more"
        >+{{ number(modelValue.length - 12, locale) }}</span
      >
      <button
        type="button"
        class="rpk__clear"
        :disabled="disabled"
        @click="$emit('update:modelValue', [])"
      >
        {{ t(`${KEY}.picker.clear`) }}
      </button>
    </div>

    <!-- The rooms, by building -->
    <div class="rpk__list" role="group" :aria-label="t(`${KEY}.picker.label`)">
      <p v-if="!groups.length" class="rpk__none">{{ t(`${KEY}.picker.none`) }}</p>
      <section v-for="group in groups" :key="group.building.id" class="rpk__group">
        <header class="rpk__group-head">
          <span>
            <b>{{ group.building.code }}</b>
            {{ localName(group.building) }}
          </span>
          <button
            type="button"
            class="rpk__all"
            :disabled="disabled"
            @click="toggleAll(group.rooms)"
          >
            {{ allChosen(group.rooms) ? t(`${KEY}.picker.none_in`) : t(`${KEY}.picker.all_in`) }}
          </button>
        </header>
        <ul class="rpk__rooms">
          <li v-for="room in group.rooms" :key="room.id">
            <label
              class="rpk__room"
              :class="{ 'is-on': chosen.has(room.id), 'is-off': !room.in_use }"
            >
              <input
                type="checkbox"
                :checked="chosen.has(room.id)"
                :disabled="disabled"
                @change="toggle(room.id)"
              />
              <span class="rpk__code">{{ room.code }}</span>
              <span class="rpk__name">{{ localName(room) }}</span>
              <span class="rpk__meta">
                <i v-if="room.lab" class="bi bi-pc-display" aria-hidden="true"></i>
                {{ t(`${KEY}.picker.seats`, { n: number(room.capacity, locale) }) }}
              </span>
            </label>
          </li>
        </ul>
      </section>
    </div>
  </div>
</template>

<script setup>
/**
 * Choosing the rooms a plan closes: searched by code or name, narrowed to a
 * building, ticked one by one or a building at a time; what is chosen shown
 * above as chips to take off again.
 */
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { KEY, number } from '@/features/emergency/lib/emergency'
import { localName } from '@/lib/names'

const props = defineProps({
  campuses: { type: Array, default: () => [] },
  modelValue: { type: Array, default: () => [] },
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['update:modelValue'])
const { t, locale } = useI18n()

const search = ref('')
const buildingId = ref('')
const chosen = computed(() => new Set(props.modelValue))

const roomById = computed(() => {
  const out = {}
  for (const campus of props.campuses) {
    for (const building of campus.buildings) for (const room of building.rooms) out[room.id] = room
  }
  return out
})

const groups = computed(() => {
  const term = search.value.trim().toLowerCase()
  const out = []
  for (const campus of props.campuses) {
    for (const building of campus.buildings) {
      if (buildingId.value && building.id !== buildingId.value) continue
      const rooms = building.rooms.filter(
        (room) =>
          !term ||
          `${room.code}`.toLowerCase().includes(term) ||
          `${room.name_ar || ''} ${room.name_en || ''}`.toLowerCase().includes(term),
      )
      if (rooms.length) out.push({ building, rooms })
    }
  }
  return out
})

function toggle(id) {
  const next = new Set(props.modelValue)
  if (next.has(id)) next.delete(id)
  else next.add(id)
  emit('update:modelValue', [...next])
}

function allChosen(rooms) {
  return rooms.every((room) => chosen.value.has(room.id))
}

function toggleAll(rooms) {
  const next = new Set(props.modelValue)
  if (allChosen(rooms)) rooms.forEach((room) => next.delete(room.id))
  else rooms.forEach((room) => next.add(room.id))
  emit('update:modelValue', [...next])
}
</script>

<style scoped>
.rpk {
  display: grid;
  gap: 10px;
}

.rpk__tools {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.rpk__search {
  position: relative;
  flex: 2 1 200px;
  display: flex;
  align-items: center;
}

.rpk__search i {
  position: absolute;
  inset-inline-start: 12px;
  font-size: 13px;
  color: var(--ot-text-muted);
}

.rpk__search input,
.rpk__select select {
  width: 100%;
  height: 40px;
  box-sizing: border-box;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.rpk__search input {
  padding: 0 12px 0 34px;
  padding-inline: 34px 12px;
}

.rpk__select {
  position: relative;
  flex: 1 1 180px;
  display: flex;
}

.rpk__select select {
  padding: 0 12px;
  padding-inline-end: 32px;
  appearance: none;
}

.rpk__select i {
  position: absolute;
  inset-block-start: 50%;
  inset-inline-end: 12px;
  transform: translateY(-50%);
  font-size: 11px;
  color: var(--ot-text-muted);
  pointer-events: none;
}

.rpk__search input:focus,
.rpk__select select:focus {
  outline: none;
  border-color: #e11d48;
  box-shadow: 0 0 0 3px color-mix(in srgb, #e11d48 15%, transparent);
}

.rpk__chosen {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
}

.rpk__count {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #be123c;
}

.rpk__chip {
  display: inline-flex;
  align-items: center;
  gap: 2px;
  padding: 2px 6px 2px 10px;
  padding-inline: 10px 6px;
  border: 1px solid color-mix(in srgb, #e11d48 35%, var(--ot-border));
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, #e11d48 8%, var(--ot-surface));
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #9f1239;
  cursor: pointer;
}

.rpk__more {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.rpk__clear,
.rpk__all {
  padding: 0;
  border: none;
  background: none;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #be123c;
  text-decoration: underline;
  text-underline-offset: 3px;
  cursor: pointer;
}

.rpk__list {
  display: grid;
  gap: 10px;
  max-height: 300px;
  padding: 4px;
  overflow-y: auto;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface-2);
}

.rpk__none {
  margin: 0;
  padding: 12px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
}

.rpk__group-head {
  position: sticky;
  top: 0;
  z-index: 1;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  padding: 6px 8px;
  border-radius: var(--ot-r-md);
  background: var(--ot-surface-2);
  font-size: var(--ot-t-xs);
  color: var(--ot-text);
}

.rpk__rooms {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(min(100%, 220px), 1fr));
  gap: 4px;
  margin: 0;
  padding: 0;
  list-style: none;
}

.rpk__room {
  display: grid;
  grid-template-columns: auto auto minmax(0, 1fr);
  align-items: center;
  gap: 2px 8px;
  padding: 6px 8px;
  border: 1px solid var(--ot-border-soft);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  cursor: pointer;
  transition: border-color var(--ot-d-fast) var(--ot-ease);
}

.rpk__room.is-on {
  border-color: color-mix(in srgb, #e11d48 45%, transparent);
  background: color-mix(in srgb, #e11d48 6%, var(--ot-surface));
}

.rpk__room.is-off {
  opacity: 0.6;
}

.rpk__room input {
  accent-color: #e11d48;
}

.rpk__code {
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.rpk__name {
  overflow: hidden;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.rpk__meta {
  grid-column: 2 / -1;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-faint);
}
</style>
