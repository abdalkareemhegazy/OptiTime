<template>
  <aside class="ex" :class="{ 'is-rail': rail }" :aria-label="t(`${KEY}.explorer.label`)">
    <!-- Folded to a rail: one button per list, and one to open it again. -->
    <template v-if="rail">
      <button
        type="button"
        class="ex__rail-btn"
        :title="t(`${KEY}.explorer.open`)"
        :aria-label="t(`${KEY}.explorer.open`)"
        @click="$emit('update:rail', false)"
      >
        <i class="bi bi-layout-sidebar-inset" aria-hidden="true"></i>
      </button>
      <button
        v-for="tab in TABS"
        :key="tab.value"
        type="button"
        class="ex__rail-btn"
        :class="{ 'is-on': list === tab.value }"
        :title="t(`${KEY}.explorer.tabs.${tab.value}`)"
        :aria-label="t(`${KEY}.explorer.tabs.${tab.value}`)"
        @click="openList(tab.value)"
      >
        <i :class="tab.icon" aria-hidden="true"></i>
        <small>{{ groups[tab.value]?.length ?? 0 }}</small>
      </button>
    </template>

    <template v-else>
      <header class="ex__head">
        <span class="ex__title">
          <i class="bi bi-compass" aria-hidden="true"></i>
          {{ t(`${KEY}.explorer.title`) }}
        </span>
        <button
          type="button"
          class="ex__fold"
          :title="t(`${KEY}.explorer.fold`)"
          :aria-label="t(`${KEY}.explorer.fold`)"
          @click="$emit('update:rail', true)"
        >
          <i class="bi bi-chevron-bar-contract" aria-hidden="true"></i>
        </button>
      </header>

      <div class="ex__tabs" role="tablist" :aria-label="t(`${KEY}.explorer.label`)">
        <button
          v-for="tab in TABS"
          :key="tab.value"
          type="button"
          role="tab"
          class="ex__tab"
          :class="{ 'is-on': list === tab.value }"
          :aria-selected="list === tab.value ? 'true' : 'false'"
          @click="list = tab.value"
        >
          <i :class="tab.icon" aria-hidden="true"></i>
          <span>{{ t(`${KEY}.explorer.tabs.${tab.value}`) }}</span>
        </button>
      </div>

      <label class="ex__search">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input v-model="needle" type="search" :placeholder="t(`${KEY}.explorer.search`)" />
      </label>

      <!-- The whole week, then what is in this list. -->
      <ul class="ex__list">
        <li>
          <button
            type="button"
            class="ex__item ex__item--all"
            :class="{ 'is-on': !focus }"
            @click="$emit('focus', '')"
          >
            <span class="ex__dot" aria-hidden="true"><i class="bi bi-grid-3x3-gap"></i></span>
            <span class="ex__text">
              <b>{{ t(`${KEY}.explorer.all`) }}</b>
              <small>{{
                t(countKey(`${KEY}.lectures`, total, { zero: true }), { count: total })
              }}</small>
            </span>
          </button>
        </li>
        <li v-for="item in shown" :key="item.value">
          <button
            type="button"
            class="ex__item"
            :class="{ 'is-on': focus === item.value, 'has-clash': item.conflicts > 0 }"
            :style="item.hue !== undefined ? { '--h': item.hue } : null"
            @click="$emit('focus', focus === item.value ? '' : item.value)"
            @mouseenter="$emit('hover', item.value)"
            @mouseleave="$emit('hover', '')"
            @focus="$emit('hover', item.value)"
            @blur="$emit('hover', '')"
          >
            <span class="ex__dot" aria-hidden="true">
              <i :class="ICON_OF[list]"></i>
            </span>
            <span class="ex__text">
              <b>{{ item.label }}</b>
              <small>{{ item.sub }}</small>
              <span v-if="item.meter !== undefined" class="ex__meter" aria-hidden="true"
                ><span
                  :class="{ 'is-over': item.over }"
                  :style="{ width: `${Math.round(Math.min(1, item.meter) * 100)}%` }"
                ></span
              ></span>
            </span>
            <span v-if="item.conflicts" class="ex__clash" :title="t(`${KEY}.explorer.clashes`)">
              <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>{{ item.conflicts }}
            </span>
            <span v-else class="ex__count">{{ item.count }}</span>
          </button>
        </li>
        <li v-if="!shown.length" class="ex__none">{{ t(`${KEY}.explorer.none`) }}</li>
      </ul>
    </template>
  </aside>
</template>

<script setup>
/**
 * What the week is made of, to narrow it to one part: a year of a
 * department (its students' week), a teacher, a room. Each shows how much
 * it holds and whether anything in it clashes; pointing at one lights its
 * lectures on the board, choosing one narrows the board to them.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { countKey } from '@/lib/countKey'
import { collatorFor } from '@/lib/formats'

const KEY = 'pages.timetableStudio'
const TABS = [
  { value: 'cohorts', icon: 'bi bi-mortarboard' },
  { value: 'teachers', icon: 'bi bi-person-video3' },
  { value: 'rooms', icon: 'bi bi-door-open' },
]
const ICON_OF = {
  cohorts: 'bi bi-mortarboard-fill',
  teachers: 'bi bi-person-fill',
  rooms: 'bi bi-door-closed-fill',
}

const props = defineProps({
  /** { cohorts, teachers, rooms }: [{ value, label, sub, count, conflicts, meter?, over? }] */
  groups: { type: Object, default: () => ({ cohorts: [], teachers: [], rooms: [] }) },
  /** The value narrowed to ('' for the whole week). */
  focus: { type: String, default: '' },
  total: { type: Number, default: 0 },
  rail: { type: Boolean, default: false },
})

const emit = defineEmits(['focus', 'hover', 'update:rail'])

const { t, locale } = useI18n()
const list = ref('cohorts')
const needle = ref('')

// A focus chosen elsewhere (the palette, a lecture) opens its list.
watch(
  () => props.focus,
  (value) => {
    const kind = { c: 'cohorts', t: 'teachers', r: 'rooms' }[`${value}`.slice(0, 1)]
    if (kind) list.value = kind
  },
  { immediate: true },
)

const collator = computed(() => collatorFor(locale.value))

const shown = computed(() => {
  const query = needle.value.trim().toLowerCase()
  const items = props.groups[list.value] ?? []
  const found = query
    ? items.filter((item) => `${item.label} ${item.sub}`.toLowerCase().includes(query))
    : items
  return list.value === 'cohorts'
    ? found
    : [...found].sort((a, b) => collator.value.compare(a.label, b.label))
})

function openList(value) {
  list.value = value
  emit('update:rail', false)
}
</script>

<style scoped>
.ex {
  display: flex;
  flex-direction: column;
  gap: 10px;
  min-width: 0;
  min-height: 0;
  padding: 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xs);
}

.ex.is-rail {
  align-items: center;
  padding: 8px 6px;
}

.ex__rail-btn {
  position: relative;
  display: grid;
  place-items: center;
  width: 40px;
  height: 40px;
  border: 0;
  border-radius: 12px;
  background: transparent;
  font: inherit;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.ex__rail-btn:hover,
.ex__rail-btn.is-on {
  background: var(--ot-brand-50);
  color: var(--ot-brand-700, #4a32cf);
}

.ex__rail-btn small {
  position: absolute;
  top: 2px;
  inset-inline-end: 2px;
  min-width: 16px;
  padding: 0 4px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3, #eef0fb);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
}

.ex__head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
}

.ex__title {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.ex__title i {
  color: var(--ot-brand-500);
}

.ex__fold {
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  border: 1px solid var(--ot-border);
  border-radius: 10px;
  background: var(--ot-surface);
  color: var(--ot-text-muted);
  cursor: pointer;
}

.ex__fold:hover {
  color: var(--ot-text);
}

.ex__tabs {
  display: grid;
  grid-template-columns: repeat(3, 1fr);
  gap: 3px;
  padding: 3px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2, #f7f8fd);
}

.ex__tab {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 5px;
  min-width: 0;
  min-height: 30px;
  padding: 0 6px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.ex__tab span {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ex__tab.is-on {
  background: var(--ot-surface);
  color: var(--ot-brand-700, #4a32cf);
  box-shadow: 0 2px 8px -3px rgba(40, 30, 120, 0.3);
}

.ex__search {
  display: flex;
  align-items: center;
  gap: 8px;
  min-height: 36px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  color: var(--ot-text-faint);
}

.ex__search:focus-within {
  border-color: var(--ot-brand-300);
  box-shadow: var(--ot-ring);
}

.ex__search input {
  flex: 1;
  min-width: 0;
  border: 0;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  outline: none;
}

.ex__list {
  display: grid;
  align-content: start;
  gap: 4px;
  min-height: 0;
  margin: 0;
  padding: 0;
  overflow: auto;
  list-style: none;
  scrollbar-width: thin;
}

.ex__item {
  --accent: var(--ot-brand-500);

  display: flex;
  align-items: center;
  gap: 10px;
  width: 100%;
  min-width: 0;
  padding: 8px 10px;
  border: 1px solid transparent;
  border-radius: 12px;
  background: transparent;
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease);
}

.ex__item[style] {
  --accent: hsl(var(--h) 70% 52%);
}

.ex__item:hover {
  background: var(--ot-surface-2, #f7f8fd);
}

.ex__item:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.ex__item.is-on {
  border-color: color-mix(in srgb, var(--accent) 45%, var(--ot-border));
  background: color-mix(in srgb, var(--accent) 9%, var(--ot-surface));
}

.ex__dot {
  display: grid;
  flex: none;
  place-items: center;
  width: 30px;
  height: 30px;
  border-radius: 10px;
  background: color-mix(in srgb, var(--accent) 14%, var(--ot-surface));
  color: var(--accent);
  font-size: var(--ot-t-sm);
}

.ex__text {
  display: grid;
  flex: 1;
  gap: 1px;
  min-width: 0;
}

/* A department's name and its year can run long: two lines before it is cut. */
.ex__text b {
  display: -webkit-box;
  overflow: hidden;
  -webkit-box-orient: vertical;
  -webkit-line-clamp: 2;
  line-clamp: 2;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  line-height: var(--ot-lh-tight);
}

.ex__text small {
  overflow: hidden;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.ex__meter {
  display: block;
  height: 3px;
  margin-top: 2px;
  overflow: hidden;
  border-radius: 2px;
  background: var(--ot-brand-50);
}

.ex__meter span {
  display: block;
  height: 100%;
  border-radius: 2px;
  background: var(--ot-brand-400);
}

.ex__meter span.is-over {
  background: #d03b3b;
}

.ex__count {
  flex: none;
  min-width: 24px;
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3, #eef0fb);
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  text-align: center;
}

.ex__clash {
  display: inline-flex;
  flex: none;
  align-items: center;
  gap: 3px;
  padding: 1px 7px;
  border-radius: var(--ot-r-pill);
  background: #fff1f2;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: #be123c;
}

.ex__none {
  padding: 16px 8px;
  font-size: var(--ot-t-sm);
  color: var(--ot-text-muted);
  text-align: center;
}

@media (prefers-reduced-motion: reduce) {
  .ex__item {
    transition: none;
  }
}
</style>
