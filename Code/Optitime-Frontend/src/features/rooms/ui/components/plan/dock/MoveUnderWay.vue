<template>
  <div v-if="view" class="moving">
    <DockHead :icon="view.icon ?? KIND_ICONS[view.kind]">
      <template #title>
        {{ t(`${KEY}.moves`, { name: view.name }) }}
        <span class="ot-code" dir="ltr">{{ view.code }}</span>
      </template>
      {{ t(`${KEY}.movesHint.${hint}`) }}
    </DockHead>
    <AppButton icon="bi bi-x-lg" size="small" @click="plan.cancel()">
      {{ t(`${KEY}.movesCancel`) }}
    </AppButton>
  </div>
</template>

<script setup>
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import AppButton from '@/components/common/AppButton.vue'
import DockHead from '@/components/register/DockHead.vue'
import { KIND_ICONS } from '@/features/rooms/lib/placeView'
import { usePlan } from '@/features/rooms/model/composables/usePlan'

/** What was picked up, and where it may be put down. */
const KEY = 'pages.roomsManagement.plan.dock'
const { t } = useI18n()
const plan = usePlan()
const view = computed(() => plan.moving.value)
const hint = computed(() =>
  view.value.kind === 'room' && !plan.house.value ? 'outside' : view.value.kind,
)
</script>

<style scoped>
.moving {
  display: grid;
  grid-template-columns: minmax(0, 1fr) auto;
  align-items: start;
  gap: var(--ot-s-3);
}

@container register (max-width: 560px) {
  .moving {
    grid-template-columns: minmax(0, 1fr);
  }
}
</style>
