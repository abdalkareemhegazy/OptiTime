<template>
  <AppDialog :open="open" :title="t(`${KEY}.renameDialog.title`)" @close="close">
    <form class="rn" @submit.prevent="save">
      <div class="rn__field">
        <label class="rn__label" for="rn-name">{{ t(`${KEY}.renameDialog.name`) }}</label>
        <input
          id="rn-name"
          v-model="name"
          class="rn__input"
          :maxlength="LIMITS.name"
          :placeholder="t(`${KEY}.versionNo`, { n: version?.version_no ?? 0 })"
          type="text"
        />
        <p class="rn__hint">{{ t(`${KEY}.newDialog.nameHint`) }}</p>
      </div>
      <div class="rn__field">
        <label class="rn__label" for="rn-notes">{{ t(`${KEY}.renameDialog.notes`) }}</label>
        <textarea
          id="rn-notes"
          v-model="notes"
          class="rn__input rn__input--area"
          :maxlength="LIMITS.note"
          rows="4"
        ></textarea>
        <p class="rn__hint">{{ t(`${KEY}.renameDialog.notesHint`) }}</p>
      </div>

      <p v-if="error" class="rn__error" role="alert">{{ error }}</p>

      <div class="rn__actions">
        <AppButton :disabled="busy" variant="quiet" @click="close">
          {{ t(`${KEY}.actions.cancel`) }}
        </AppButton>
        <AppButton
          :disabled="!changed"
          icon="bi bi-check2"
          :loading="busy"
          type="submit"
          variant="primary"
        >
          {{ t(`${KEY}.actions.save`) }}
        </AppButton>
      </div>
    </form>
  </AppDialog>
</template>

<script setup>
/** A version's name and drafting note, changed at any time before it is archived. */
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import AppDialog from '@/components/common/AppDialog.vue'
import { KEY, LIMITS } from '@/features/schedule-versions/lib/versions'

const props = defineProps({
  open: { type: Boolean, default: false },
  version: { type: Object, default: null },
  busy: { type: Boolean, default: false },
  error: { type: String, default: '' },
})

const emit = defineEmits(['close', 'save'])

const { t } = useI18n()

const name = ref('')
const notes = ref('')

watch(
  () => props.open,
  (open) => {
    if (!open) return
    name.value = props.version?.name ?? ''
    notes.value = props.version?.notes ?? ''
  },
  { immediate: true },
)

const changed = computed(
  () =>
    name.value.trim() !== String(props.version?.name ?? '').trim() ||
    notes.value.trim() !== String(props.version?.notes ?? '').trim(),
)

function close() {
  if (!props.busy) emit('close')
}

function save() {
  if (!changed.value || props.busy) return
  emit('save', { name: name.value.trim() || null, notes: notes.value.trim() || null })
}
</script>

<style scoped>
.rn {
  display: grid;
  gap: 16px;
}

.rn__field {
  display: grid;
  gap: 6px;
}

.rn__label {
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.rn__input {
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

.rn__input--area {
  height: auto;
  padding: 9px 12px;
  line-height: var(--ot-lh-base);
  resize: vertical;
}

.rn__input:focus {
  outline: none;
  border-color: #7c3aed;
  box-shadow: var(--ot-ring);
}

.rn__hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-faint);
}

.rn__error {
  margin: 0;
  padding: 9px 12px;
  border-radius: var(--ot-r-md);
  background: #fff1f2;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: #be123c;
}

.rn__actions {
  display: flex;
  flex-wrap: wrap;
  justify-content: flex-end;
  gap: 8px;
}
</style>
