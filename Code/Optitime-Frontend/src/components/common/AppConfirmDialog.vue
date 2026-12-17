<template>
  <AppDialog :open="open" :title="title" @close="$emit('cancel')">
    <p class="confirm__text">{{ message }}</p>
    <div class="confirm__actions">
      <AppButton :disabled="busy" @click="$emit('cancel')">
        {{ cancelText }}
      </AppButton>
      <AppButton
        :variant="danger ? 'destroy' : 'primary'"
        :icon="danger ? 'bi bi-trash3' : ''"
        :loading="busy"
        @click="$emit('confirm')"
      >
        {{ confirmText }}
      </AppButton>
    </div>
  </AppDialog>
</template>

<script setup>
import AppButton from '@/components/common/AppButton.vue'
import AppDialog from '@/components/common/AppDialog.vue'

defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, required: true },
  message: { type: String, required: true },
  confirmText: { type: String, default: 'Confirm' },
  cancelText: { type: String, default: 'Cancel' },
  danger: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
})

defineEmits(['confirm', 'cancel'])
</script>

<style scoped>
.confirm__text {
  margin: 0 0 24px;
  color: var(--ot-text-muted);
}

.confirm__actions {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}
</style>
