<template>
  <!--
    A dropdown's options under their headings, inside the page's own <select>.
    The list itself is the browser's: nothing here is styled.
  -->
  <template v-for="group in groups" :key="`group:${group.label}`">
    <optgroup v-if="group.label" :label="group.label">
      <option
        v-for="option in group.options"
        :key="`${option.value}`"
        :value="option.value"
        :disabled="option.disabled"
      >
        {{ option.label }}
      </option>
    </optgroup>
    <template v-else>
      <option
        v-for="option in group.options"
        :key="`${option.value}`"
        :value="option.value"
        :disabled="option.disabled"
      >
        {{ option.label }}
      </option>
    </template>
  </template>
</template>

<script setup>
/** Groups as `groupOptions` builds them: `[{ label, options: [{ value, label, disabled }] }]`. */
defineProps({
  groups: { type: Array, default: () => [] },
})
</script>
