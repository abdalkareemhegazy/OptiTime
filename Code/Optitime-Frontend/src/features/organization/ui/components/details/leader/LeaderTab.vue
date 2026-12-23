<template>
  <div class="ot-about">
    <LeaderNow :desk="desk" :view="view" />
    <Transition name="ot-swap">
      <LeaderPick v-if="desk.state.picking" :desk="desk" :view="view" />
    </Transition>
    <LeaderDuties :view="view" />
    <LeaderHistory :desk="desk" :view="view" />
  </div>
</template>

<script setup>
import { useLeaderDesk } from '@/features/organization/model/composables/useLeaderDesk'
import LeaderDuties from '@/features/organization/ui/components/details/leader/LeaderDuties.vue'
import LeaderHistory from '@/features/organization/ui/components/details/leader/LeaderHistory.vue'
import LeaderNow from '@/features/organization/ui/components/details/leader/LeaderNow.vue'
import LeaderPick from '@/features/organization/ui/components/details/leader/LeaderPick.vue'

/**
 * Who leads a faculty, department or office, named in place: who holds it
 * now and how, choosing someone else or nobody, what the post lets its holder
 * do, and who held it before.
 */
const props = defineProps({ view: { type: Object, required: true } })
const desk = useLeaderDesk(() => props.view)
</script>
