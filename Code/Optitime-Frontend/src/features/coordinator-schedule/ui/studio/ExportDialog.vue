<template>
  <AppDialog :open="open" :title="t(`${KEY}.export.title`)" @close="$emit('close')">
    <div class="xd">
      <!-- What to take out: asked only where there is more than the whole week. -->
      <fieldset v-if="hasParts" class="xd__set">
        <legend>{{ t(`${KEY}.export.what`) }}</legend>
        <label class="xd__choice">
          <input v-model="scope" type="radio" value="all" />
          <span>{{ t(`${KEY}.export.scopes.all`) }}</span>
        </label>
        <label v-if="focusLabel" class="xd__choice">
          <input v-model="scope" type="radio" value="focus" />
          <span>{{ t(`${KEY}.export.scopes.focus`, { name: focusLabel }) }}</span>
        </label>
        <label v-if="types.length" class="xd__choice">
          <input v-model="scope" type="radio" value="one" />
          <span>{{ t(`${KEY}.export.scopes.one`) }}</span>
        </label>
        <div v-if="scope === 'one'" class="xd__pick">
          <select v-model="type" :aria-label="t(`${KEY}.export.type`)">
            <option v-for="name in types" :key="name" :value="name">
              {{ t(`${KEY}.explorer.tabs.${name}`) }}
            </option>
          </select>
          <select v-model="value" :aria-label="t(`${KEY}.export.which`)">
            <GroupedOptions :groups="choices" />
          </select>
        </div>
        <label v-if="types.length && format !== 'ics'" class="xd__choice">
          <input v-model="scope" type="radio" value="each" />
          <span>{{ t(`${KEY}.export.scopes.each`) }}</span>
        </label>
        <div v-if="scope === 'each'" class="xd__pick">
          <select v-model="type" :aria-label="t(`${KEY}.export.type`)">
            <option v-for="name in types" :key="name" :value="name">
              {{ t(`${KEY}.export.eachOf.${name}`, { count: (lists[name] ?? []).length }) }}
            </option>
          </select>
        </div>
      </fieldset>

      <!-- In what form. -->
      <fieldset class="xd__set">
        <legend>{{ t(`${KEY}.export.how`) }}</legend>
        <div class="xd__formats">
          <button
            v-for="item in FORMATS"
            :key="item.value"
            type="button"
            class="xd__format"
            :class="{ 'is-on': format === item.value }"
            :aria-pressed="format === item.value ? 'true' : 'false'"
            @click="format = item.value"
          >
            <i :class="item.icon" aria-hidden="true"></i>
            <b>{{ t(`${KEY}.export.formats.${item.value}`) }}</b>
            <small>{{ hints[item.value] || t(`${KEY}.export.formatHints.${item.value}`) }}</small>
          </button>
        </div>
      </fieldset>

      <!-- Anything the page adds: where to subscribe, say. -->
      <slot></slot>

      <footer class="xd__foot">
        <button type="button" class="xd__btn" @click="$emit('close')">
          {{ t(`${KEY}.export.cancel`) }}
        </button>
        <button type="button" class="xd__btn xd__btn--go" :disabled="busy || !ready" @click="go">
          <i
            :class="busy ? 'bi bi-arrow-repeat xd__spin' : 'bi bi-box-arrow-up'"
            aria-hidden="true"
          ></i>
          {{ t(`${KEY}.export.go`) }}
        </button>
      </footer>
    </div>
  </AppDialog>
</template>

<script setup>
/**
 * Taking a timetable out of OptiTime: the whole week, the part the page is
 * narrowed to, one cohort, teacher or room, or a page for each of them — as
 * a PDF, straight to the printer, as an Excel workbook, or as a calendar
 * file a phone or Outlook opens. A page with no parts (a person's own week)
 * asks only for the form.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppDialog from '@/components/common/AppDialog.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import { useOptionGroups } from '@/lib/useOptionGroups'

const KEY = 'pages.timetableStudio'
const TYPES = ['cohorts', 'teachers', 'rooms']
const FORMATS = [
  { value: 'pdf', icon: 'bi bi-filetype-pdf' },
  { value: 'print', icon: 'bi bi-printer' },
  { value: 'xlsx', icon: 'bi bi-file-earmark-spreadsheet' },
  { value: 'ics', icon: 'bi bi-calendar2-week' },
]

const props = defineProps({
  open: { type: Boolean, default: false },
  focusLabel: { type: String, default: '' },
  /** { cohorts, teachers, rooms }: [{ value, label, section }], `section` its heading in the list. */
  lists: { type: Object, default: () => ({}) },
  busy: { type: Boolean, default: false },
  /** A format's own line where the page's file holds less (or more) than the Studio's: { xlsx: '…' }. */
  hints: { type: Object, default: () => ({}) },
})

const emit = defineEmits(['export', 'close'])

const { t } = useI18n()
const scope = ref('all')
const format = ref('pdf')
const type = ref('cohorts')
const value = ref('')

watch(
  () => props.open,
  (isOpen) => {
    if (!isOpen) return
    scope.value = props.focusLabel ? 'focus' : 'all'
  },
)

/** The kinds that have anything in them: a person's own week has none. */
const types = computed(() => TYPES.filter((name) => (props.lists[name] ?? []).length))
const hasParts = computed(() => Boolean(props.focusLabel) || types.value.length > 0)

// The first kind with anything in it, when the one chosen has nothing.
watch(
  types,
  (kinds) => {
    if (kinds.length && !kinds.includes(type.value)) type.value = kinds[0]
  },
  { immediate: true },
)

const { groupChoices } = useOptionGroups()

/** The list under its headings, as the board's own list shows it. */
const choices = computed(() =>
  groupChoices(props.lists[type.value] ?? [], {
    value: (item) => item.value,
    label: (item) => item.label,
    heading: (item) => item.section,
    // A department's years keep their own order.
    keepOrder: type.value === 'cohorts',
  }),
)

// The first in the list as it is shown, when the one chosen is not in it.
watch(
  choices,
  (groups) => {
    const values = groups.flatMap((group) => group.options.map((option) => option.value))
    if (!values.includes(value.value)) value.value = values[0] ?? ''
  },
  { immediate: true },
)

// A page for each one is for paper, or a sheet each in a workbook; a calendar takes the week.
watch(format, (next) => {
  if (scope.value === 'each' && next === 'ics') scope.value = 'all'
})

const ready = computed(() => scope.value !== 'one' || Boolean(value.value))

function go() {
  emit('export', { format: format.value, scope: scope.value, type: type.value, value: value.value })
}
</script>

<style scoped>
.xd {
  display: grid;
  gap: 14px;
}

.xd__set {
  display: grid;
  gap: 8px;
  margin: 0;
  padding: 0;
  border: 0;
}

.xd__set legend {
  margin-bottom: 4px;
  font-size: var(--ot-t-sm);
  font-weight: 700;
}

.xd__choice {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  cursor: pointer;
}

.xd__pick {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  padding-inline-start: 26px;
}

.xd__pick select {
  flex: 1 1 180px;
  min-height: 38px;
  padding: 0 10px;
  border: 1px solid var(--ot-border);
  border-radius: 10px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
}

.xd__formats {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(120px, 1fr));
  gap: 8px;
}

.xd__format {
  display: grid;
  justify-items: start;
  gap: 2px;
  padding: 10px 12px;
  border: 1px solid var(--ot-border);
  border-radius: 12px;
  background: var(--ot-surface);
  font: inherit;
  color: var(--ot-text);
  text-align: start;
  cursor: pointer;
}

.xd__format i {
  font-size: var(--ot-t-lg);
  color: var(--ot-brand-500);
}

.xd__format b {
  font-size: var(--ot-t-sm);
}

.xd__format small {
  font-size: var(--ot-t-2xs);
  color: var(--ot-text-muted);
}

.xd__format.is-on {
  border-color: var(--ot-brand-400);
  background: var(--ot-brand-50);
  box-shadow: 0 0 0 2px color-mix(in srgb, var(--ot-brand-500) 25%, transparent);
}

.xd__format:focus-visible,
.xd__btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.xd__foot {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}

.xd__btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 40px;
  padding: 0 16px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  cursor: pointer;
}

.xd__btn--go {
  border: 0;
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
}

.xd__btn:disabled {
  opacity: 0.6;
  cursor: progress;
}

.xd__spin {
  animation: ot-spin 0.9s linear infinite;
}
</style>
