<template>
  <LendForm act="transfer" :units="units" />
</template>

<script setup>
import LendForm from '@/features/equipment/ui/components/acts/LendForm.vue'

/** What somebody has passed on to somebody else: the one's custody ends as the other's begins. */
defineProps({ units: { type: Array, required: true } })
</script>
