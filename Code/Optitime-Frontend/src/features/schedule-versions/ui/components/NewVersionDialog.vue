<template>
  <AppDialog :open="open" :title="t(`${KEY}.newDialog.title`)" @close="close">
    <form class="nv" @submit.prevent="submit">
      <div class="nv__field">
        <span class="nv__label">{{ t(`${KEY}.newDialog.from`) }}</span>
        <div class="nv__choices" role="radiogroup" :aria-label="t(`${KEY}.newDialog.from`)">
          <label class="nv__choice" :class="{ 'is-on': !fromId }">
            <input v-model="fromId" type="radio" name="nv-from" value="" />
            <i class="bi bi-file-earmark-plus" aria-hidden="true"></i>
            <span>{{ t(`${KEY}.newDialog.empty`) }}</span>
          </label>
          <label
            v-for="item in sources"
            :key="item.id"
            class="nv__choice"
            :class="{ 'is-on': fromId === item.id }"
          >
            <input v-model="fromId" type="radio" name="nv-from" :value="item.id" />
            <i class="bi bi-files" aria-hidden="true"></i>
            <span class="nv__choice-text">
              {{ t(`${KEY}.newDialog.copyOf`, { name: versionLabel(item) }) }}
              <small
                >{{ scopeLabel(item, locale) }} · {{ t(`${KEY}.statuses.${item.status}`) }}</small
              >
            </span>
          </label>
        </div>
      </div>

      <div class="nv__field">
        <label class="nv__label" for="nv-scope">{{ t(`${KEY}.newDialog.scope`) }}</label>
        <div class="nv__select">
          <i class="bi bi-diagram-3" aria-hidden="true"></i>
          <select id="nv-scope" v-model="facultyId" :disabled="Boolean(source)">
            <option v-if="allowWhole || source" value="">{{ t(`${KEY}.wholeInstitution`) }}</option>
            <option v-for="faculty in scopeOptions" :key="faculty.id" :value="faculty.id">
              {{ localName(faculty) }}
            </option>
          </select>
          <i class="bi bi-chevron-down nv__chev" aria-hidden="true"></i>
        </div>
        <p class="nv__hint">{{ t(`${KEY}.newDialog.scopeHint`) }}</p>
        <p v-if="wholeInForce && facultyId" class="nv__warn" role="status">
          <i class="bi bi-sign-stop" aria-hidden="true"></i>
          {{ t(`${KEY}.panel.scopeClash`) }}
        </p>
      </div>

      <div class="nv__field">
        <label class="nv__label" for="nv-name">{{ t(`${KEY}.newDialog.name`) }}</label>
        <input
          id="nv-name"
          v-model="name"
          class="nv__input"
          :maxlength="LIMITS.name"
          :placeholder="t(`${KEY}.newDialog.namePlaceholder`)"
          type="text"
        />
        <p class="nv__hint">{{ t(`${KEY}.newDialog.nameHint`) }}</p>
      </div>

      <p v-if="error" class="nv__error" role="alert">{{ error }}</p>

      <div class="nv__actions">
        <AppButton :disabled="busy" variant="quiet" @click="close">
          {{ t(`${KEY}.actions.cancel`) }}
        </AppButton>
        <AppButton
          :disabled="!canSubmit"
          icon="bi bi-plus-lg"
          :loading="busy"
          type="submit"
          variant="primary"
        >
          {{ t(`${KEY}.newDialog.create`) }}
        </AppButton>
      </div>
    </form>
  </AppDialog>
</template>

<script setup>
/**
 * A new version of the term's timetable: empty, for the whole institution
 * or one faculty, or a copy of one of the term's versions (which keeps that
 * version's scope), with a name if it is to have one.
 */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppDialog from '@/components/common/AppDialog.vue'
import { KEY, LIMITS, scopeLabel, versionLabel } from '@/features/schedule-versions/lib/versions'
import { localName } from '@/lib/names'

const props = defineProps({
  open: { type: Boolean, default: false },
  /** The faculties a version may be made for. */
  faculties: { type: Array, default: () => [] },
  /** A version for the whole institution may be made. */
  allowWhole: { type: Boolean, default: false },
  /** The whole institution's version is in force: a faculty's is not published over it. */
  wholeInForce: { type: Boolean, default: false },
  /** The term's versions a copy may start from. */
  versions: { type: Array, default: () => [] },
  /** What the dialog opens on: { fromId, facultyId }. */
  start: { type: Object, default: () => ({}) },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['close', 'create'])

const { t, locale } = useI18n()

const fromId = ref('')
const facultyId = ref('')
const name = ref('')

const sources = computed(() => props.versions.filter((item) => item.lectures_count > 0))
const source = computed(() => sources.value.find((item) => item.id === fromId.value) ?? null)

/** A copy keeps its source's scope, which may be one the person could not start empty. */
const scopeOptions = computed(() => {
  const own = props.faculties
  const theirs = source.value?.faculty
  if (theirs && !own.some((item) => item.id === theirs.id)) return [...own, theirs]
  return own
})

const canSubmit = computed(
  () => !props.busy && (Boolean(source.value) || props.allowWhole || Boolean(facultyId.value)),
)

watch(
  () => props.open,
  (open) => {
    if (!open) return
    fromId.value = props.start?.fromId ?? ''
    facultyId.value =
      props.start?.facultyId ?? (props.allowWhole ? '' : (props.faculties[0]?.id ?? ''))
    name.value = ''
  },
  { immediate: true },
)

watch(source, (item) => {
  if (item) facultyId.value = item.faculty?.id ?? ''
})

function close() {
  if (!props.busy) emit('close')
}

function submit() {
  if (!canSubmit.value) return
  emit('create', {
    faculty_id: source.value ? (source.value.faculty?.id ?? null) : facultyId.value || null,
    name: name.value.trim() || null,
    clone_from_id: source.value?.id ?? null,
  })
}
</script>

<style scoped>
.nv {
  display: grid;
  gap: 16px;
}

.nv__field {
  display: grid;
  gap: 6px;
}

.nv__label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.nv__choices {
  display: grid;
  gap: 6px;
  max-height: 248px;
  overflow-y: auto;
  padding: 2px;
}

.nv__choice {
  position: relative;
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 10px 12px;
  border: 1px solid var(--ot-border);
  border-radius: 12px;
  background: var(--ot-surface);
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    background var(--ot-d-fast) var(--ot-ease);
}

.nv__choice input {
  position: absolute;
  opacity: 0;
  pointer-events: none;
}

.nv__choice i {
  color: var(--ot-text-faint);
}

.nv__choice.is-on {
  border-color: #7c3aed;
  background: color-mix(in srgb, #7c3aed 8%, var(--ot-surface));
}

.nv__choice.is-on i {
  color: #6d28d9;
}

.nv__choice:focus-within {
  box-shadow: var(--ot-ring);
}

.nv__choice-text {
  display: grid;
  gap: 2px;
  min-width: 0;
  overflow-wrap: anywhere;
}

.nv__choice-text small {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-faint);
}

.nv__select {
  position: relative;
  display: flex;
  align-items: center;
  gap: 8px;
  height: 42px;
  padding-inline-start: 12px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 11px;
  background: var(--ot-surface);
  color: var(--ot-text-faint);
}

.nv__select select {
  flex: 1;
  min-width: 0;
  height: 100%;
  padding-inline-end: 30px;
  border: none;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text);
  appearance: none;
  cursor: pointer;
}

.nv__select select:disabled {
  cursor: not-allowed;
  opacity: 0.7;
}

.nv__select select:focus-visible {
  outline: none;
}

.nv__select:focus-within {
  border-color: #7c3aed;
  box-shadow: var(--ot-ring);
}

.nv__chev {
  position: absolute;
  inset-inline-end: 12px;
  font-size: 10px;
  pointer-events: none;
}

.nv__input {
  width: 100%;
  box-sizing: border-box;
  height: 42px;
  padding: 0 12px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 11px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.nv__input:focus {
  outline: none;
  border-color: #7c3aed;
  box-shadow: var(--ot-ring);
}

.nv__warn {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 9px 12px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, var(--ot-amber) 12%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-base);
  color: #92400e;
}

.nv__hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-faint);
}

.nv__error {
  margin: 0;
  padding: 9px 12px;
  border-radius: var(--ot-r-md);
  background: #fff1f2;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #be123c;
}

.nv__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
}
</style>
