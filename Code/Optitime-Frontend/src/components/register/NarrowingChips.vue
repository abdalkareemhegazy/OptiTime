<template>
  <div class="chips">
    <TransitionGroup tag="ul" name="ot-list" class="chips__list">
      <li v-for="chip in chips" :key="chip.key">
        <button
          type="button"
          class="chips__chip"
          :aria-label="t(`${KEY}.remove`, { what: chip.text })"
          @click="emit('remove', chip.key)"
        >
          <i v-if="chip.key === 'q'" class="bi bi-search" aria-hidden="true"></i>
          <span class="chips__text">{{ chip.text }}</span>
          <i class="bi bi-x-lg chips__x" aria-hidden="true"></i>
        </button>
      </li>
    </TransitionGroup>
    <button type="button" class="ot-link chips__clear" @click="emit('clear')">
      {{ t(`${KEY}.clearAll`) }}
    </button>
  </div>
</template>

<script setup>
import { useI18n } from 'vue-i18n'

/** Everything a register is narrowed by, each with a press to take it away. */
const KEY = 'common.register'

defineProps({
  /** The words searched for have the key `q`. @type {Array<{ key: string, text: string }>} */
  chips: { type: Array, required: true },
})
const emit = defineEmits(['remove', 'clear'])

const { t } = useI18n()
</script>

<style scoped>
.chips {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: var(--ot-s-2) var(--ot-s-3);
  padding: 0 var(--ot-s-5) var(--ot-s-3);
}

.chips__list {
  display: contents;
  margin: 0;
  padding: 0;
  list-style: none;
}

.chips__chip {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-2);
  max-inline-size: 260px;
  min-block-size: var(--ot-control-sm);
  padding-inline: var(--ot-s-3) var(--ot-s-2);
  border: 0;
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-50);
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-brand-700);
  cursor: pointer;
  transition:
    background-color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
  animation: ot-pop var(--ot-d-base) var(--ot-ease-out) both;
}

.chips__text {
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.chips__x {
  font-size: var(--ot-t-2xs);
  opacity: 0.7;
}

.chips__chip:active {
  transform: scale(0.96);
}

.chips__chip:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.chips__clear {
  font-size: var(--ot-t-sm);
}

@media (hover: hover) and (pointer: fine) {
  .chips__chip:hover {
    background: var(--ot-brand-100);
  }

  .chips__chip:hover .chips__x {
    opacity: 1;
  }
}

@container register (max-width: 720px) {
  .chips {
    padding-inline: var(--ot-s-4);
  }
}

@media (prefers-reduced-motion: reduce) {
  .chips__chip {
    animation: none;
  }
}
</style>
