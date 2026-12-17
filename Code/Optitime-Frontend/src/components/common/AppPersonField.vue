<template>
  <div class="ot-field" :class="{ 'is-invalid': error }">
    <div class="ot-field__top">
      <label class="ot-field__label" :for="fieldId">{{ label }}</label>
    </div>

    <!-- Chosen: who, and a press to choose another. -->
    <div v-if="model" class="person">
      <span class="ot-row__mark" aria-hidden="true">{{ initialsOf(localName(model)) }}</span>
      <span class="ot-row__body">
        <span class="ot-row__title">{{ localName(model) }}</span>
        <span class="ot-row__meta">
          {{ about(model) }}
          <span v-if="model.number" class="ot-code" dir="ltr">{{ model.number }}</span>
        </span>
      </span>
      <AppButton size="small" variant="quiet" @click="another">
        {{ t(`${KEY}.another`) }}
      </AppButton>
    </div>

    <template v-else>
      <div class="ot-inset">
        <i class="bi bi-search" aria-hidden="true"></i>
        <input
          :id="fieldId"
          ref="box"
          v-model="typed"
          class="ot-input"
          type="search"
          role="combobox"
          autocomplete="off"
          aria-autocomplete="list"
          spellcheck="false"
          :aria-activedescendant="people[active] ? `${fieldId}-${active}` : undefined"
          :aria-controls="`${fieldId}-list`"
          :aria-expanded="people.length ? 'true' : 'false'"
          :aria-invalid="error ? 'true' : undefined"
          :placeholder="t(`${KEY}.placeholder`)"
          @keydown.down.prevent="move(1)"
          @keydown.up.prevent="move(-1)"
          @keydown.enter.prevent="choose(people[active])"
        />
      </div>
      <ul
        v-show="people.length"
        :id="`${fieldId}-list`"
        class="found ot-list"
        role="listbox"
        :aria-label="label"
      >
        <li
          v-for="(person, index) in people"
          :id="`${fieldId}-${index}`"
          :key="person.id"
          class="ot-row is-link"
          :class="{ 'is-selected': index === active }"
          role="option"
          :aria-selected="index === active ? 'true' : 'false'"
          @click="choose(person)"
          @pointerenter="active = index"
        >
          <span class="ot-row__mark" aria-hidden="true">{{ initialsOf(localName(person)) }}</span>
          <span class="ot-row__body">
            <span class="ot-row__title">{{ localName(person) }}</span>
            <span class="ot-row__meta">
              {{ about(person) }}
              <span v-if="person.number" class="ot-code" dir="ltr">{{ person.number }}</span>
            </span>
          </span>
        </li>
      </ul>
      <p v-if="say" class="ot-field__help" role="status">{{ say }}</p>
    </template>

    <p v-if="error" class="ot-field__error" role="alert">
      <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>{{ error }}
    </p>
  </div>
</template>

<script setup>
import { computed, nextTick, ref, shallowRef, useId, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import { factLine } from '@/lib/formats'
import { initialsOf, localName } from '@/lib/names'
import { useSettled } from '@/lib/useSettled'

/**
 * Somebody of the university, found by their name, number or e-mail as it is
 * typed: the arrows go through who was found, Enter or a press chooses. Who
 * was chosen stands in the box's place, with a press to choose another.
 */
const KEY = 'common.person'

const props = defineProps({
  label: { type: String, required: true },
  error: { type: String, default: '' },
  /** Asks who answers the words: `[{ id, name, name_en, number, role, department }]`. */
  find: { type: Function, required: true },
})
/** The person chosen, as `find` gives them; nobody yet. */
const model = defineModel({ type: Object, default: null })

const { t } = useI18n()
const fieldId = useId()

const typed = ref('')
const people = shallowRef([])
const active = ref(0)
/** 'asking', 'none' or 'failed', while there is nobody to choose from. */
const state = ref('')
const say = computed(() => (state.value ? t(`${KEY}.${state.value}`) : ''))

const settled = useSettled(() => typed.value)
let asked = 0
watch(settled, async (words) => {
  const mine = ++asked
  if (!words) {
    people.value = []
    state.value = ''
    return
  }
  if (!people.value.length) state.value = 'asking'
  try {
    const found = await props.find(words)
    if (mine !== asked) return
    people.value = found
    state.value = found.length ? '' : 'none'
  } catch {
    if (mine !== asked) return
    people.value = []
    state.value = 'failed'
  }
  active.value = 0
})

/** What tells two people of one name apart, beside their number. */
const about = ({ role, department }) => factLine([localName(role), localName(department)])

function move(step) {
  const { length } = people.value
  if (length) active.value = (active.value + step + length) % length
}

function choose(person) {
  if (person) model.value = person
}

const box = ref(null)
async function another() {
  model.value = null
  await nextTick()
  box.value?.focus()
  box.value?.select()
}
</script>

<style scoped>
.person,
.found {
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-sm);
  background: var(--ot-surface);
}

.person {
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  align-items: center;
  gap: var(--ot-s-3);
  padding: var(--ot-s-2) var(--ot-s-3);
  animation: ot-settle var(--ot-d-base) var(--ot-ease-out) both;
}

/* Four or five are in sight; the rest are a scroll away. */
.found {
  max-block-size: calc(var(--ot-s-16) * 4);
  overflow-y: auto;
  overscroll-behavior: contain;
}

.found > .ot-row {
  padding: var(--ot-s-2) var(--ot-s-3);
}

@media (prefers-reduced-motion: reduce) {
  .person {
    animation: none;
  }
}
</style>
