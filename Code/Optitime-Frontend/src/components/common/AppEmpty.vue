<template>
  <div class="ot-empty" :class="{ 'is-error': error }">
    <span class="ot-empty__seal"><i :class="icon" aria-hidden="true"></i></span>
    <h3 class="ot-empty__title">{{ title }}</h3>
    <p v-if="text" class="ot-empty__text">{{ text }}</p>
    <slot />
  </div>
</template>

<script setup>
/** Where there is nothing to show: why, and (its slot) the press that helps. */
defineProps({
  icon: { type: String, required: true },
  title: { type: String, required: true },
  text: { type: String, default: '' },
  /** It could not be read, rather than there being none. */
  error: { type: Boolean, default: false },
})
</script>
