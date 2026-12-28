<template>
  <AppDialog :open="open" :title="title" @close="close">
    <form class="dd" :class="`is-${kind}`" @submit.prevent="confirm">
      <div class="dd__lead">
        <span class="dd__art" aria-hidden="true">
          <span class="dd__ring"></span>
          <i :class="ICONS[kind] || 'bi bi-check2'"></i>
        </span>
        <p class="dd__text">{{ t(`${KEY}.decisions.${kind}.text`) }}</p>
      </div>

      <!-- Publishing: what it replaces, and what follows into it -->
      <template v-if="kind === 'publish'">
        <p v-if="scopeClash" class="dd__note is-bad">
          <i class="bi bi-sign-stop" aria-hidden="true"></i>
          {{ t(`${KEY}.panel.scopeClash`) }}
        </p>
        <p v-else-if="replaces.length" class="dd__note">
          <i class="bi bi-arrow-left-right" aria-hidden="true"></i>
          {{ t(`${KEY}.panel.replaces`, { names: replaces.join(listJoiner) }) }}
        </p>
        <p v-else class="dd__note">
          <i class="bi bi-stars" aria-hidden="true"></i>
          {{ t(`${KEY}.panel.replacesNothing`) }}
        </p>
        <p v-if="replaces.length && !scopeClash" class="dd__note is-ok">
          <i class="bi bi-box-arrow-in-down" aria-hidden="true"></i>
          {{ t(`${KEY}.decisions.publish.carries`) }}
        </p>
      </template>

      <!-- The checklist, run for submitting, or as it came back with a refusal -->
      <ChecklistView v-if="showChecklist" :checklist="checklist" compact :running="checking" />

      <div v-if="kind !== 'withdraw'" class="dd__field">
        <label class="dd__label" :for="`${uid}-note`">
          {{ kind === 'return' ? t(`${KEY}.decisions.note`) : t(`${KEY}.decisions.noteOptional`) }}
        </label>
        <textarea
          :id="`${uid}-note`"
          ref="noteEl"
          v-model="note"
          class="dd__input"
          :class="{ 'is-invalid': noteMissing }"
          :maxlength="LIMITS.note"
          :placeholder="t(`${KEY}.decisions.${kind}.placeholder`)"
          :aria-invalid="noteMissing ? 'true' : 'false'"
          rows="3"
        ></textarea>
        <p v-if="noteMissing" class="dd__error">{{ t(`${KEY}.decisions.return.required`) }}</p>
      </div>

      <div v-if="error || problems.length" class="dd__refused" role="alert">
        <p v-if="error">
          <i class="bi bi-x-octagon-fill" aria-hidden="true"></i>
          {{ error }}
        </p>
        <ul v-if="problems.length">
          <li v-for="problem in problems" :key="problem">{{ problem }}</li>
        </ul>
      </div>

      <div class="dd__actions">
        <AppButton :disabled="busy" variant="quiet" @click="close">
          {{ t(`${KEY}.actions.cancel`) }}
        </AppButton>
        <AppButton
          :disabled="blocked"
          :icon="ICONS[kind]"
          :loading="busy"
          type="submit"
          :variant="kind === 'return' || kind === 'withdraw' ? 'danger' : 'primary'"
        >
          {{ t(`${KEY}.decisions.${kind}.confirm`) }}
        </AppButton>
      </div>
    </form>
  </AppDialog>
</template>

<script setup>
/**
 * One step of a version's workflow, asked for before it is taken: submit
 * (with its checklist run first), withdraw, return (a note is needed),
 * approve, publish (what it replaces and what follows into it). A refusal
 * stays in the dialog, in words, with the checklist or the seating problems
 * that caused it.
 */
import { computed, nextTick, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppDialog from '@/components/common/AppDialog.vue'
import { KEY, LIMITS, versionTitle } from '@/features/schedule-versions/lib/versions'
import ChecklistView from '@/features/schedule-versions/ui/components/ChecklistView.vue'

const props = defineProps({
  open: { type: Boolean, default: false },
  /** submit | withdraw | return | approve | publish */
  kind: { type: String, default: 'submit' },
  version: { type: Object, default: null },
  busy: { type: Boolean, default: false },
  /** Why the last attempt was refused, already in words. */
  error: { type: String, default: '' },
  /** The checklist to show: run before submitting, or returned with a refusal. */
  checklist: { type: Object, default: null },
  checking: { type: Boolean, default: false },
  /** Seating problems a publication was refused for, already in words. */
  problems: { type: Array, default: () => [] },
  /** The versions a publication would archive, by name. */
  replaces: { type: Array, default: () => [] },
  scopeClash: { type: Boolean, default: false },
})

const emit = defineEmits(['close', 'confirm'])

const ICONS = {
  submit: 'bi bi-send',
  withdraw: 'bi bi-arrow-counterclockwise',
  return: 'bi bi-arrow-return-left',
  approve: 'bi bi-patch-check',
  publish: 'bi bi-broadcast',
}

const { t, locale } = useI18n()
const uid = `dd-${Math.random().toString(36).slice(2, 8)}`
const note = ref('')
const tried = ref(false)
const noteEl = ref(null)

const title = computed(() =>
  t(`${KEY}.decisions.${props.kind}.title`, { name: versionTitle(props.version) }),
)
const listJoiner = computed(() => (locale.value === 'ar' ? '، ' : ', '))

const showChecklist = computed(
  () =>
    props.checking || Boolean(props.checklist && (props.kind === 'submit' || !props.checklist.ok)),
)

const noteMissing = computed(() => props.kind === 'return' && tried.value && !note.value.trim())

/** What stops the step before it is asked for. */
const blocked = computed(() => {
  if (props.busy) return true
  if (props.kind === 'publish' && props.scopeClash) return true
  if (props.kind === 'submit' && (props.checking || (props.checklist && !props.checklist.ok))) {
    return true
  }
  return false
})

watch(
  () => props.open,
  (open) => {
    if (!open) return
    note.value = ''
    tried.value = false
    if (props.kind === 'return') nextTick(() => noteEl.value?.focus())
  },
)

function close() {
  if (!props.busy) emit('close')
}

function confirm() {
  tried.value = true
  if (blocked.value) return
  if (props.kind === 'return' && !note.value.trim()) {
    noteEl.value?.focus()
    return
  }
  emit('confirm', note.value.trim())
}
</script>

<style scoped>
.dd {
  display: grid;
  gap: 14px;
}

.dd__lead {
  display: flex;
  align-items: flex-start;
  gap: 14px;
}

.dd__art {
  position: relative;
  flex: none;
  display: grid;
  place-items: center;
  width: 52px;
  height: 52px;
  border-radius: 50%;
  background: linear-gradient(140deg, #8b5cf6, #6d28d9);
  color: #fff;
  font-size: 21px;
  box-shadow: 0 12px 26px -12px rgba(109, 40, 217, 0.7);
}

.dd.is-return .dd__art,
.dd.is-withdraw .dd__art {
  background: linear-gradient(140deg, #fb7185, #be123c);
  box-shadow: 0 12px 26px -12px rgba(190, 18, 60, 0.6);
}

.dd.is-approve .dd__art {
  background: linear-gradient(140deg, #2dd4bf, #0f766e);
  box-shadow: 0 12px 26px -12px rgba(15, 118, 110, 0.6);
}

.dd.is-publish .dd__art {
  background: linear-gradient(140deg, #34d399, #047857);
  box-shadow: 0 12px 26px -12px rgba(4, 120, 87, 0.6);
}

.dd__ring {
  position: absolute;
  inset: 0;
  border-radius: 50%;
  border: 2px solid currentColor;
  opacity: 0;
  animation: ring 2.4s var(--ot-ease-out) infinite;
}

@keyframes ring {
  0% {
    transform: scale(1);
    opacity: 0.6;
  }
  100% {
    transform: scale(1.6);
    opacity: 0;
  }
}

.dd__text {
  margin: 0;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.dd__note {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
  padding: 9px 12px;
  border-radius: var(--ot-r-md);
  background: color-mix(in srgb, #6366f1 9%, var(--ot-surface));
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-base);
  color: #3730a3;
}

.dd__note.is-ok {
  background: color-mix(in srgb, var(--ot-emerald) 10%, var(--ot-surface));
  color: #065f46;
}

.dd__note.is-bad {
  background: #fff1f2;
  color: #9f1239;
}

.dd__field {
  display: grid;
  gap: 6px;
}

.dd__label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.dd__input {
  width: 100%;
  box-sizing: border-box;
  padding: 9px 12px;
  border: 1px solid var(--ot-border-strong);
  border-radius: 11px;
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text);
  resize: vertical;
}

.dd__input:focus {
  outline: none;
  border-color: #7c3aed;
  box-shadow: var(--ot-ring);
}

.dd__input.is-invalid {
  border-color: #e11d48;
}

.dd__error {
  margin: 0;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #be123c;
}

.dd__refused {
  display: grid;
  gap: 6px;
  padding: 10px 12px;
  border-radius: var(--ot-r-md);
  background: #fff1f2;
  color: #9f1239;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  line-height: var(--ot-lh-base);
}

.dd__refused p {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin: 0;
}

.dd__refused ul {
  display: grid;
  gap: 3px;
  margin: 0;
  padding-inline-start: 26px;
  font-weight: 600;
}

.dd__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
}

@media (prefers-reduced-motion: reduce) {
  .dd__ring {
    animation: none;
  }
}
</style>
