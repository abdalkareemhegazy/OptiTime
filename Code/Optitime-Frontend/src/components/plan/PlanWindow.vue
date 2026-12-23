<template>
  <span
    class="win"
    :class="[`is-${state}`, { 'is-faint': faint }]"
    :style="{ '--span': span, '--use': `${use}%` }"
    aria-hidden="true"
  ></span>
</template>

<script setup>
/**
 * A room from outside its building: a window in the ink of its state, as wide
 * as the room seats, its light as high as there is of what the page draws.
 * One with nothing to say of it is a frame with no glass (`aside`), one out
 * of service is barred (`closed`), and one that needs somebody is red
 * (`lacking`).
 */
defineProps({
  state: { type: String, required: true },
  span: { type: Number, default: 1 },
  /** How high its light is, of a hundred. */
  use: { type: Number, default: 0 },
  /** Not among the rooms asked for. */
  faint: { type: Boolean, default: false },
})
</script>

<style scoped>
.win {
  --glass: color-mix(in srgb, var(--tone) 16%, var(--ot-surface));

  flex: none;
  inline-size: calc(var(--win) * var(--span) + var(--win-gap, 0px) * (var(--span) - 1));
  block-size: calc(var(--win) * 0.82);
  border: 1px solid color-mix(in srgb, var(--tone) 55%, var(--ot-surface));
  border-radius: 2px;
  background: linear-gradient(
    to top,
    color-mix(in srgb, var(--tone) 62%, var(--ot-surface)) var(--use),
    var(--glass) 0
  );
  transition: opacity var(--ot-d-base) var(--ot-ease);
}

.win.is-lacking {
  background: var(--tone);
}

.win.is-aside {
  background: var(--ot-surface);
}

.win.is-closed {
  background: repeating-linear-gradient(
    90deg,
    color-mix(in srgb, var(--tone) 60%, transparent) 0 1px,
    var(--glass) 1px 4px
  );
}

.win.is-faint {
  opacity: 0.2;
}
</style>
