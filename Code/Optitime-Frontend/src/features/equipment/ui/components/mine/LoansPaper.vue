<template>
  <section class="ot-paper" :aria-label="title">
    <header class="ot-paper__head">
      <h2 class="ot-paper__title">{{ title }}</h2>
      <span class="ot-paper__count">{{ devices(total) }}</span>
    </header>
    <ul class="ot-list">
      <slot v-for="(loan, at) in pageItems" :key="loan.id" :loan="loan" :at="at" />
    </ul>
    <AppPagination
      v-if="total > PAGE_SIZE_OPTIONS[0]"
      class="ot-register__pages"
      :from="from"
      :page="page"
      :page-size="pageSize"
      :to="to"
      :total="total"
      @update:page="setPage"
      @update:page-size="setPageSize"
    />
  </section>
</template>

<script setup>
import AppPagination from '@/components/common/AppPagination.vue'
import { useEquipmentWords } from '@/features/equipment/model/composables/useEquipmentWords'
import { PAGE_SIZE_OPTIONS, usePagination } from '@/lib/usePagination'

/** Loans of the reader's under one title, a page of them at a time; the row is the slot's. */
const props = defineProps({
  title: { type: String, required: true },
  /** As lib/custody.js reads them. */
  loans: { type: Array, required: true },
})

const { devices } = useEquipmentWords()
const { page, pageSize, pageItems, total, from, to, setPage, setPageSize } = usePagination(
  () => props.loans,
  { pageSize: PAGE_SIZE_OPTIONS[0], storageKey: 'equipment-mine' },
)
</script>
