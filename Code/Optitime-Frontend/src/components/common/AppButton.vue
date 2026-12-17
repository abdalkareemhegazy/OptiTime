<template>
  <component
    :is="tag"
    class="ot-btn"
    :class="[
      LOOKS[variant],
      { [`is-${size}`]: size, 'is-block': block, 'is-icon': !$slots.default },
    ]"
    :type="tag === 'button' ? type : undefined"
    :disabled="tag === 'button' ? stopped : undefined"
    :aria-disabled="stopped ? 'true' : undefined"
    :aria-busy="loading ? 'true' : undefined"
  >
    <span v-if="loading" class="ot-btn__spin" aria-hidden="true"></span>
    <i v-else-if="icon" :class="icon" aria-hidden="true"></i>
    <span v-if="$slots.default" class="ot-btn__label">
      <template v-if="loading && loadingLabel">{{ loadingLabel }}</template>
      <slot v-else />
    </span>
    <i v-if="arrow" class="bi bi-arrow-left ot-btn__arrow" aria-hidden="true"></i>
  </component>
</template>

<script setup>
import { computed } from 'vue'

/**
 * The button of the whole interface; its look is in assets/ui/buttons.css.
 * One primary on a screen. `danger` offers something that deletes or rejects,
 * `destroy` is the last press that does it. Without words it is its icon
 * alone, and is told what it does by its `aria-label`.
 */
const LOOKS = {
  primary: 'is-primary',
  ghost: 'is-ghost',
  quiet: 'is-quiet',
  danger: 'is-danger',
  destroy: 'is-danger is-solid',
}

const props = defineProps({
  variant: { type: String, default: 'ghost' },
  /** '' | 'small' | 'large' */
  size: { type: String, default: '' },
  icon: { type: String, default: '' },
  /** An arrow after the words, the way the reader goes on. */
  arrow: { type: Boolean, default: false },
  block: { type: Boolean, default: false },
  tag: { type: String, default: 'button' },
  type: { type: String, default: 'button' },
  loading: { type: Boolean, default: false },
  loadingLabel: { type: String, default: '' },
  disabled: { type: Boolean, default: false },
})

const stopped = computed(() => props.disabled || props.loading)
</script>
