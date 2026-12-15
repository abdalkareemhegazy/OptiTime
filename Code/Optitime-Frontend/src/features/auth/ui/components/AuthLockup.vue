<template>
  <span class="lockup" :class="{ 'is-stacked': stacked }">
    <BrandMark class="lockup__mark" :busy="busy" />
    <span class="lockup__names">
      <span class="lockup__name">{{ t('common.appName') }}</span>
      <span v-if="institution" class="lockup__institution">{{ institution }}</span>
    </span>
  </span>
</template>

<script setup>
import { useI18n } from 'vue-i18n'
import BrandMark from '@/components/common/BrandMark.vue'

/** The system's mark and name, with the institution's under it where there is room. */
defineProps({
  institution: { type: String, default: '' },
  /** The mark over the name, in the middle of the page. */
  stacked: { type: Boolean, default: false },
  busy: { type: Boolean, default: false },
})

const { t } = useI18n()
</script>

<style scoped>
.lockup {
  display: inline-flex;
  align-items: center;
  gap: var(--ot-s-3);
  min-inline-size: 0;
}

.lockup__names {
  display: grid;
  min-inline-size: 0;
}

.lockup__name {
  font-family: var(--ot-font-en);
  font-size: var(--ot-t-md);
  font-weight: 700;
  line-height: var(--ot-lh-tight);
  color: var(--ot-text);
}

.lockup__institution {
  overflow: hidden;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.lockup.is-stacked {
  flex-direction: column;
  text-align: center;
}

.is-stacked .lockup__mark {
  --size: 76px;

  animation: ot-stamp var(--ot-d-scene) var(--ot-ease-spring) both;
}

.is-stacked .lockup__name {
  font-size: var(--ot-t-lg);
}

@media (prefers-reduced-motion: reduce) {
  .is-stacked .lockup__mark {
    animation: none;
  }
}
</style>
