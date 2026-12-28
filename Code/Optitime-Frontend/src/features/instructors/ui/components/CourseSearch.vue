<template>
  <div class="cs" @focusout="onFocusOut">
    <label class="cs__box" :class="{ 'is-open': expanded }">
      <span class="ot-visually-hidden">{{ t(`${KEY}.courses.searchLabel`) }}</span>
      <i class="bi bi-search cs__icon" aria-hidden="true"></i>
      <input
        ref="inputEl"
        v-model="query"
        :aria-activedescendant="active >= 0 ? `${uid}-opt-${active}` : undefined"
        aria-autocomplete="list"
        :aria-controls="`${uid}-list`"
        :aria-expanded="expanded ? 'true' : 'false'"
        class="cs__input"
        :disabled="disabled"
        :placeholder="t(`${KEY}.courses.searchPlaceholder`)"
        role="combobox"
        spellcheck="false"
        type="search"
        @focus="onFocus"
        @keydown.down.prevent="move(1)"
        @keydown.up.prevent="move(-1)"
        @keydown.enter.prevent="pickActive"
        @keydown.esc="onEscape"
      />
      <i v-if="searching" class="bi bi-arrow-repeat cs__spin" aria-hidden="true"></i>
    </label>

    <transition name="cs-drop">
      <div v-if="expanded" class="cs__drop">
        <p v-if="failed" class="cs__note cs__note--error" role="alert">
          {{ t(`${KEY}.errors.search`) }}
        </p>
        <p v-else-if="!results.length && !searching" class="cs__note">
          {{ t(`${KEY}.courses.noMatches`) }}
        </p>
        <ul :id="`${uid}-list`" class="cs__list" role="listbox">
          <li
            v-for="(course, index) in results"
            :id="`${uid}-opt-${index}`"
            :key="course.id"
            class="cs__option"
            :class="{ 'is-active': index === active, 'is-taken': listed.has(course.id) }"
            role="option"
            :aria-disabled="listed.has(course.id) ? 'true' : undefined"
            :aria-selected="index === active ? 'true' : 'false'"
            @mousedown.prevent="pick(course)"
            @mouseenter="active = index"
          >
            <bdi class="cs__code" dir="ltr">{{ course.code }}</bdi>
            <span class="cs__name">
              {{ localName(course) }}
              <small v-if="course.department">{{ localName(course.department) }}</small>
            </span>
            <span v-if="course.has_lab" class="cs__lab" :title="t(`${KEY}.courses.hasLab`)">
              <i class="bi bi-cpu" aria-hidden="true"></i>
            </span>
            <span v-if="listed.has(course.id)" class="cs__taken">
              <i class="bi bi-check2" aria-hidden="true"></i>
              {{ t(`${KEY}.courses.listed`) }}
            </span>
            <span v-else class="cs__add" aria-hidden="true">
              <i class="bi bi-plus-lg"></i>
            </span>
          </li>
        </ul>
      </div>
    </transition>
  </div>
</template>

<script setup>
/**
 * Finds a course to add to the ones a teacher can teach, by code or by name
 * in either language. A combobox: the arrows move through what was found,
 * Enter adds it, Escape closes the list (and only the list). Courses already
 * listed show as such and cannot be added twice.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { teachingProfileService } from '@/features/instructors/api/teachingProfile.service'
import { KEY } from '@/features/instructors/lib/teachingProfile'
import { localName } from '@/lib/names'

const props = defineProps({
  /** Ids of the courses already on the list. */
  listed: { type: Set, default: () => new Set() },
  disabled: { type: Boolean, default: false },
})

const emit = defineEmits(['pick'])

const { t } = useI18n()
const uid = `cs-${Math.random().toString(36).slice(2, 8)}`

const inputEl = ref(null)
const query = ref('')
const results = ref([])
const searching = ref(false)
const failed = ref(false)
const open = ref(false)
const active = ref(-1)
let timer = null
let ticket = 0

const expanded = computed(() => open.value && query.value.trim().length > 0)

async function search(words) {
  const mine = ++ticket
  searching.value = true
  failed.value = false
  try {
    const found = await teachingProfileService.courseOptions(words)
    if (mine !== ticket) return
    results.value = found
    active.value = found.findIndex((course) => !props.listed.has(course.id))
  } catch {
    if (mine === ticket) {
      results.value = []
      failed.value = true
    }
  } finally {
    if (mine === ticket) searching.value = false
  }
}

watch(query, (words) => {
  clearTimeout(timer)
  const trimmed = words.trim()
  if (!trimmed) {
    ticket += 1
    results.value = []
    searching.value = false
    return
  }
  open.value = true
  timer = setTimeout(() => search(trimmed), 250)
})

onBeforeUnmount(() => clearTimeout(timer))

function onFocus() {
  if (query.value.trim()) open.value = true
}

function move(step) {
  if (!expanded.value || !results.value.length) return
  const count = results.value.length
  let next = active.value
  for (let i = 0; i < count; i += 1) {
    next = (next + step + count) % count
    if (!props.listed.has(results.value[next].id)) break
  }
  active.value = next
}

function pick(course) {
  if (!course || props.listed.has(course.id)) return
  emit('pick', course)
  // Ready for the next one.
  query.value = ''
  open.value = false
  active.value = -1
  inputEl.value?.focus()
}

function pickActive() {
  if (expanded.value) pick(results.value[active.value])
}

/** Leaving the search folds its list away; it comes back on returning. */
function onFocusOut(event) {
  if (!event.currentTarget.contains(event.relatedTarget)) open.value = false
}

/** Closes the list without closing the panel around it. */
function onEscape(event) {
  if (!expanded.value) return
  event.stopPropagation()
  open.value = false
}
</script>

<style scoped>
.cs {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
}

.cs__box {
  position: relative;
  display: flex;
  align-items: center;
  height: 44px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 12px;
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-xs);
  transition:
    border-color var(--ot-d-base) var(--ot-ease),
    box-shadow var(--ot-d-base) var(--ot-ease);
}

.cs__box:focus-within {
  border-color: var(--ot-emerald);
  box-shadow: 0 0 0 4px color-mix(in srgb, var(--ot-emerald) 14%, transparent);
}

.cs__icon {
  width: 40px;
  text-align: center;
  color: var(--ot-text-faint);
}

.cs__input {
  flex: 1;
  min-width: 0;
  height: 100%;
  padding-inline-end: 12px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  outline: none;
}

.cs__spin {
  margin-inline-end: 12px;
  color: var(--ot-text-faint);
  animation: ot-spin 900ms linear infinite;
}

/* The results open under the box, in the flow: inside a scrolling panel
   nothing is clipped and the panel scrolls to them. */
.cs__drop {
  margin-top: 6px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-md);
  overflow: hidden;
}

.cs__note {
  margin: 0;
  padding: 12px 14px;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
}

.cs__note--error {
  color: #be123c;
  font-weight: 600;
}

.cs__list {
  max-height: 264px;
  margin: 0;
  padding: 4px;
  overflow-y: auto;
  overscroll-behavior: contain;
  list-style: none;
}

.cs__list:empty {
  display: none;
}

.cs__option {
  display: flex;
  align-items: center;
  gap: 10px;
  min-height: 44px;
  padding: 6px 10px;
  border-radius: 10px;
  cursor: pointer;
}

.cs__option.is-active {
  background: color-mix(in srgb, var(--ot-emerald) 9%, var(--ot-surface));
}

.cs__option.is-taken {
  cursor: default;
  opacity: 0.6;
}

.cs__code {
  flex: none;
  min-width: 64px;
  font-size: var(--ot-t-xs);
  font-weight: 700;
  color: #047857;
}

.cs__name {
  flex: 1;
  min-width: 0;
  display: grid;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text);
  overflow-wrap: anywhere;
}

.cs__name small {
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.cs__lab {
  flex: none;
  color: #0e7490;
  font-size: 12px;
}

.cs__taken {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.cs__add {
  flex: none;
  display: grid;
  place-items: center;
  width: 26px;
  height: 26px;
  border-radius: 8px;
  background: color-mix(in srgb, var(--ot-emerald) 14%, transparent);
  color: #047857;
  font-size: 12px;
}

.cs-drop-enter-active,
.cs-drop-leave-active {
  transition:
    opacity var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-fast) var(--ot-ease);
}

.cs-drop-enter-from,
.cs-drop-leave-to {
  opacity: 0;
  transform: translateY(-4px);
}

@media (prefers-reduced-motion: reduce) {
  .cs__spin {
    animation: none;
  }

  .cs-drop-enter-active,
  .cs-drop-leave-active {
    transition: none;
  }
}
</style>
