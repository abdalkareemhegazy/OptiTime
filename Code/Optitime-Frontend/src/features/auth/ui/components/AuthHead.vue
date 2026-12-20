<template>
  <header class="auth-form__head">
    <span v-if="badge" class="ot-badge is-brand is-plain">
      <i :class="badgeIcon" aria-hidden="true"></i>{{ badge }}
    </span>
    <component :is="tag" class="auth-form__title">{{ title }}</component>
    <p v-if="text" class="auth-form__text">{{ text }}</p>
  </header>
</template>

<script setup>
/** What a form of these pages is for: its name with the ink rule under it, and a line about it. */
defineProps({
  title: { type: String, required: true },
  text: { type: String, default: '' },
  badge: { type: String, default: '' },
  badgeIcon: { type: String, default: 'bi bi-shield-lock-fill' },
  /** The page's own title, or a step inside a dialog that has one. */
  tag: { type: String, default: 'h1' },
})
</script>
