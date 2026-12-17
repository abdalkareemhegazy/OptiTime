<template>
  <section class="ot-form__group">
    <label class="ot-switch">
      <AppToggleSwitch
        :model-value="editor.draft[field]"
        @update:model-value="editor.setField(field, $event)"
      />
      <span>
        <b>{{ label }}</b>
        <small>{{ hint }}</small>
      </span>
    </label>
  </section>
</template>

<script setup>
import AppToggleSwitch from '@/components/common/AppToggleSwitch.vue'

/** Whether it is open, at the foot of its file: what closing it does is said under it. */
defineProps({
  /** What edits it: `draft` and `setField`. */
  editor: { type: Object, required: true },
  label: { type: String, required: true },
  hint: { type: String, required: true },
  field: { type: String, default: 'is_active' },
})
</script>
