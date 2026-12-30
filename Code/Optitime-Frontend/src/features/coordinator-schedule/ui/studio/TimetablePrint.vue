<template>
  <!-- The sheets a print is made of: drawn behind the application, outside its
       frame, so a print runs to as many pages as they take. -->
  <Teleport to="body">
    <div v-if="sheets.length" class="st-print" aria-hidden="true">
      <PrintSheet
        v-for="sheet in sheets"
        :key="sheet.key"
        :days="sheet.days"
        :lane="sheet.lane"
        :sessions="sheet.sessions"
        :show-teacher="sheet.showTeacher"
        :slots="slots"
        :subtitle="sheet.subtitle"
        :title="sheet.title"
      />
    </div>
  </Teleport>
</template>

<script setup>
/**
 * The pages `useTimetableExport` sends to the printer, one `PrintSheet` each,
 * and the print rules that show them alone, each on a page of A4 across.
 */
import PrintSheet from '@/features/coordinator-schedule/ui/studio/PrintSheet.vue'

defineProps({
  /** [{ key, title, subtitle, sessions, showTeacher, days, lane }] */
  sheets: { type: Array, default: () => [] },
  /** The grid's steps (its breaks). */
  slots: { type: Array, default: () => [] },
})
</script>

<style>
/* Behind the application, out of sight, until the printer takes them. */
.st-print {
  position: fixed;
  top: 0;
  left: 0;
  z-index: -1;
  display: grid;
  gap: 24px;
  pointer-events: none;
}

@media print {
  @page {
    size: A4 landscape;
    margin: 6mm;
  }

  body.ot-printing > *:not(.st-print) {
    display: none !important;
  }

  body.ot-printing .st-print {
    position: static !important;
    display: block !important;
  }

  body.ot-printing .st-print > * {
    zoom: 0.95;
    break-after: page;
  }

  body.ot-printing .st-print > *:last-child {
    break-after: auto;
  }
}
</style>
