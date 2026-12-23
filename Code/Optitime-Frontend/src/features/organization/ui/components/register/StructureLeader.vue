<template>
  <span v-if="view.leader" class="leader">
    <span class="ot-reg__title">{{ view.leader.name }}</span>
    <span class="ot-reg__under" :class="{ 'ot-lack': view.leader.lapsed || view.leader.soon }">
      {{ holds(view) }}
    </span>
  </span>
  <span v-else :class="{ 'ot-lack': view.isOpen }">{{ vacant(view) }}</span>
</template>

<script setup>
import { useLeaderWords } from '@/features/organization/model/composables/useLeaderWords'

/**
 * Who leads a row, and how: the post, acting until a date, or named but no
 * longer holding it; a post nobody holds says so.
 */
defineProps({ view: { type: Object, required: true } })
const { holds, vacant } = useLeaderWords()
</script>
