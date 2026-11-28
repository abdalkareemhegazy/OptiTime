<template>
  <div class="app-data-table">
    <div v-if="showSearch" class="app-data-table__toolbar">
      <AppSearchField
        compact
        :placeholder="searchPlaceholder"
        :model-value="searchValue"
        @update:model-value="$emit('update:searchValue', $event)"
      />
    </div>

    <div class="table-responsive">
      <table class="table align-middle mb-0 app-data-table__table">
        <thead>
          <tr>
            <th
              v-for="column in columns"
              :key="column.key"
              :class="['text-start', column.headerClass]"
            >
              {{ column.label }}
            </th>
          </tr>
        </thead>
        <tbody>
          <tr v-if="visibleRows.length === 0">
            <td :colspan="columns.length" class="text-center text-secondary py-4">
              {{ emptyText }}
            </td>
          </tr>
          <tr v-for="row in visibleRows" :key="row[rowKey]">
            <td
              v-for="column in columns"
              :key="`${row[rowKey]}-${column.key}`"
              :class="['text-start', column.cellClass]"
            >
              <slot :name="`cell-${column.key}`" :row="row">
                {{ row[column.key] }}
              </slot>
            </td>
          </tr>
        </tbody>
      </table>
    </div>

    <AppPagination
      v-if="paginated"
      :busy="loading"
      :from="range.from"
      :page="currentPage"
      :page-size="currentPageSize"
      :page-size-options="pageSizeOptions"
      :to="range.to"
      :total="rowCount"
      @update:page="changePage"
      @update:page-size="changePageSize"
    />
  </div>
</template>

<script setup>
import { computed, watch } from 'vue'
import AppPagination from '@/components/common/AppPagination.vue'
import AppSearchField from '@/components/common/AppSearchField.vue'
import { PAGE_SIZE_OPTIONS, usePagination } from '@/lib/usePagination'

const props = defineProps({
  columns: { type: Array, required: true },
  rows: { type: Array, default: () => [] },
  rowKey: { type: String, default: 'id' },
  emptyText: { type: String, default: 'No records found' },
  showSearch: { type: Boolean, default: false },
  searchValue: { type: String, default: '' },
  searchPlaceholder: { type: String, default: 'Search...' },

  /**
   * Rows per page. 0 shows every row at once.
   *
   * With `total` left at 0 the table pages through `rows` itself. Pass `total`
   * (and keep `page` in step) when the server sends one page at a time; `rows`
   * is then that page and the table only asks for another.
   */
  pageSize: { type: Number, default: 0 },
  pageSizeOptions: { type: Array, default: () => [...PAGE_SIZE_OPTIONS] },
  total: { type: Number, default: 0 },
  page: { type: Number, default: 1 },
  /** Waits for the server while a page is on its way. */
  loading: { type: Boolean, default: false },
  /** Remembers the chosen page size in this browser. */
  storageKey: { type: String, default: '' },
})

const emit = defineEmits(['update:searchValue', 'update:page', 'update:pageSize'])

const fromServer = computed(() => props.total > 0)

const pagination = usePagination(() => props.rows, {
  pageSize: props.pageSize || undefined,
  storageKey: props.storageKey,
})

const paginated = computed(() => props.pageSize > 0 && rowCount.value > 0)
const rowCount = computed(() => (fromServer.value ? props.total : pagination.total.value))
const currentPage = computed(() => (fromServer.value ? props.page : pagination.page.value))
const currentPageSize = computed(() =>
  fromServer.value ? props.pageSize : pagination.pageSize.value,
)
const visibleRows = computed(() =>
  fromServer.value || props.pageSize === 0 ? props.rows : pagination.pageItems.value,
)

const range = computed(() => {
  if (!fromServer.value) return { from: pagination.from.value, to: pagination.to.value }
  const from = rowCount.value ? (props.page - 1) * props.pageSize + 1 : 0
  return { from, to: Math.min(rowCount.value, props.page * props.pageSize) }
})

function changePage(page) {
  if (fromServer.value) emit('update:page', page)
  else pagination.setPage(page)
}

function changePageSize(size) {
  if (!fromServer.value) pagination.setPageSize(size)
  emit('update:pageSize', size)
}

// Searching starts again from the first page.
watch(
  () => props.searchValue,
  () => {
    if (!fromServer.value) pagination.reset()
  },
)
</script>

<style scoped>
.app-data-table__toolbar {
  padding: 0.75rem 0.9rem;
  border-bottom: 1px solid #f1f5f9;
}
</style>
