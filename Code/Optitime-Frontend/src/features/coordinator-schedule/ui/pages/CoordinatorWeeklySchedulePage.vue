<template>
  <div ref="studioEl" class="st" :class="[`is-${layout}`, { 'is-focus': focusMode }]">
    <!-- ================= The studio's bar ================= -->
    <header class="st__head">
      <div class="st__brand">
        <span class="st__logo" aria-hidden="true"><i class="bi bi-grid-1x2-fill"></i></span>
        <div class="st__titles">
          <span class="st__eyebrow">
            {{ localName(activeSemester) || t('pages.coordinatorWeeklySchedule.hero.noSemester') }}
            <template v-if="scopeName"> · {{ scopeName }}</template>
          </span>
          <h1 class="st__title">{{ t('pages.timetableStudio.title') }}</h1>
        </div>
        <span class="chip" :class="`chip--${statusKey}`">
          <span class="chip__dot" aria-hidden="true"></span>
          {{ t(`pages.coordinatorWeeklySchedule.hero.status.${statusKey}`) }}
        </span>
        <transition name="swap" mode="out-in">
          <span v-if="hasUnsavedChanges" key="unsaved" class="chip chip--unsaved">
            <i class="bi bi-pencil-fill" aria-hidden="true"></i>
            {{ t('pages.coordinatorWeeklySchedule.hero.unsaved') }}
          </span>
          <span v-else-if="initialized" key="saved" class="chip chip--saved">
            <i class="bi bi-cloud-check-fill" aria-hidden="true"></i>
            {{ t('pages.coordinatorWeeklySchedule.hero.saved') }}
          </span>
        </transition>
      </div>

      <div class="st__actions">
        <button
          type="button"
          class="st__cmd"
          :title="t('pages.timetableStudio.palette.open')"
          @click="paletteOpen = true"
        >
          <i class="bi bi-command" aria-hidden="true"></i>
          <span>{{ t('pages.timetableStudio.palette.short') }}</span>
          <kbd>Ctrl K</kbd>
        </button>
        <div
          class="hist"
          role="group"
          :aria-label="`${t('pages.coordinatorWeeklySchedule.actions.undo')} / ${t('pages.coordinatorWeeklySchedule.actions.redo')}`"
        >
          <button
            type="button"
            class="hist__btn"
            :disabled="!editable || !history.canUndo.value"
            :title="`${t('pages.coordinatorWeeklySchedule.actions.undo')} (Ctrl+Z)`"
            :aria-label="t('pages.coordinatorWeeklySchedule.actions.undo')"
            @click="undo"
          >
            <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
          </button>
          <button
            type="button"
            class="hist__btn"
            :disabled="!editable || !history.canRedo.value"
            :title="`${t('pages.coordinatorWeeklySchedule.actions.redo')} (Ctrl+Shift+Z)`"
            :aria-label="t('pages.coordinatorWeeklySchedule.actions.redo')"
            @click="redo"
          >
            <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
          </button>
        </div>
        <button
          type="button"
          class="st__icon-btn"
          :title="t('pages.timetableStudio.export.title')"
          :aria-label="t('pages.timetableStudio.export.title')"
          :disabled="!shownSessions.length"
          @click="exportOpen = true"
        >
          <i class="bi bi-box-arrow-up" aria-hidden="true"></i>
        </button>
        <button
          v-if="layout !== 'phone'"
          type="button"
          class="st__icon-btn"
          :class="{ 'is-on': focusMode }"
          :title="
            focusMode
              ? t('pages.timetableStudio.focusModeOff')
              : t('pages.timetableStudio.focusModeOn')
          "
          :aria-label="
            focusMode
              ? t('pages.timetableStudio.focusModeOff')
              : t('pages.timetableStudio.focusModeOn')
          "
          :aria-pressed="focusMode ? 'true' : 'false'"
          @click="focusMode = !focusMode"
        >
          <i
            :class="focusMode ? 'bi bi-fullscreen-exit' : 'bi bi-arrows-fullscreen'"
            aria-hidden="true"
          ></i>
        </button>
        <AppButton
          v-if="canUpdate"
          :disabled="!editable || !hasUnsavedChanges"
          icon="bi bi-cloud-arrow-up"
          :loading="saving"
          :variant="hasUnsavedChanges ? 'primary' : 'ghost'"
          @click="save"
        >
          {{
            saving
              ? t('pages.coordinatorWeeklySchedule.actions.saving')
              : t('pages.coordinatorWeeklySchedule.actions.save')
          }}
        </AppButton>
        <!-- A version is sent for approval. -->
        <AppButton
          v-if="initialized && canSubmit"
          :disabled="!canAskSubmit"
          icon="bi bi-send"
          :loading="decisions.decision.checking"
          @click="askSubmit"
        >
          {{ t('pages.coordinatorWeeklySchedule.actions.submit') }}
        </AppButton>
      </div>
    </header>

    <template v-if="!focusMode">
      <!-- The version of the term's timetable on the board (Phase 6, step 5). -->
      <VersionBar
        v-if="initialized"
        :busy="versionBusy || saving"
        :can-create="canCreateVersion"
        :editable="canUpdate && versionEditable"
        :semester-id="activeSemester?.id ?? ''"
        :term-locked="generating"
        :terms="boardTerms"
        :version="version"
        :versions="termVersions"
        @comments="commentsOpen = true"
        @new="newVersion"
        @switch="changeVersion"
        @term="changeTerm"
        @withdraw="decisions.ask('withdraw', version)"
      />

      <!-- Whether the term's timetable may be worked on now, once it is given windows. -->
      <WindowNotice :state="timetablingWindow" />

      <!-- Worth reading once: checks that could not run, lectures the grid cannot draw. -->
      <div v-if="referenceGaps.length || strandedSessions > 0" class="st__notes">
        <div v-if="referenceGaps.length" class="st__note" role="status">
          <i class="bi bi-cloud-slash" aria-hidden="true"></i>
          <span class="st__note-text">
            <strong>{{ t('pages.coordinatorWeeklySchedule.gaps.title') }}</strong>
            {{ t('pages.coordinatorWeeklySchedule.gaps.body') }}
            {{
              referenceGaps
                .map((gap) => t(`pages.coordinatorWeeklySchedule.gaps.${gap}`))
                .join(' · ')
            }}
          </span>
        </div>
        <div v-if="strandedSessions > 0" class="st__note" role="status">
          <i class="bi bi-rulers" aria-hidden="true"></i>
          <span class="st__note-text">
            <strong>{{
              t('pages.coordinatorWeeklySchedule.stranded.title', { count: strandedSessions })
            }}</strong>
            {{ t('pages.coordinatorWeeklySchedule.stranded.text') }}
          </span>
        </div>
      </div>
    </template>

    <StudioKpis :items="kpis" @open="openKpi" />

    <!-- ================= Explorer · board · assistant ================= -->
    <div
      class="st__body"
      :class="{
        'has-rail': explorerAsRail,
        'has-panel': panelShown && !panelFloating,
      }"
    >
      <StudioExplorer
        v-if="explorerShown"
        class="st__explorer"
        :class="{ 'is-floating': explorerFloating }"
        :focus="focus"
        :groups="explorerGroups"
        :rail="explorerAsRail"
        :total="shownSessions.length"
        @focus="setFocus"
        @hover="hoverValue = $event"
        @update:rail="setExplorerRail"
      />
      <!-- The explorer over the board, or a sheet on a phone, is set aside by
           a tap beside it; the panel's drawer on a tablet leaves the board
           workable, so a suggested place can be seen where it is. -->
      <button
        v-if="explorerFloating || (panelShown && layout === 'phone')"
        type="button"
        class="st__scrim"
        :aria-label="t('pages.timetableStudio.panel.close')"
        @click="closeFloating"
      ></button>

      <main ref="boardEl" class="st__canvas">
        <div class="st__tools">
          <label class="st__search">
            <i class="bi bi-search" aria-hidden="true"></i>
            <input
              ref="searchEl"
              v-model="query"
              type="search"
              :placeholder="t('pages.coordinatorWeeklySchedule.toolbar.search')"
            />
            <kbd aria-hidden="true">/</kbd>
          </label>

          <button
            type="button"
            class="st__toggle st__toggle--danger"
            :class="{ 'is-on': conflictsOnly }"
            :aria-pressed="conflictsOnly ? 'true' : 'false'"
            @click="conflictsOnly = !conflictsOnly"
          >
            <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
            <span>{{ t('pages.coordinatorWeeklySchedule.toolbar.conflictsOnly') }}</span>
            <span class="st__count">{{ stats.conflicted }}</span>
          </button>

          <transition name="swap">
            <span v-if="highlightIds" class="st__match">
              {{
                t('pages.coordinatorWeeklySchedule.toolbar.matching', {
                  count: highlightIds.size,
                })
              }}
              <button type="button" @click="clearLens">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
                {{ t('pages.coordinatorWeeklySchedule.actions.clearFilters') }}
              </button>
            </span>
          </transition>

          <span class="st__spacer"></span>

          <button
            v-if="editable"
            type="button"
            class="st__toggle"
            :class="{ 'is-on': buildingByHand }"
            :aria-pressed="buildingByHand ? 'true' : 'false'"
            :title="t('pages.coordinatorWeeklySchedule.addLecture.byHandHint')"
            @click="buildingByHand = !buildingByHand"
          >
            <i class="bi bi-pencil-square" aria-hidden="true"></i>
            <span>{{ t('pages.coordinatorWeeklySchedule.addLecture.byHand') }}</span>
          </button>
          <button
            v-if="editable && buildingByHand && shownSessions.length"
            type="button"
            class="st__toggle st__toggle--warn"
            :title="t('pages.coordinatorWeeklySchedule.addLecture.clearHint')"
            @click="clearBoard"
          >
            <i class="bi bi-eraser" aria-hidden="true"></i>
            <span>{{ t('pages.coordinatorWeeklySchedule.addLecture.clear') }}</span>
          </button>
          <button
            v-if="!panelShown && layout !== 'phone'"
            type="button"
            class="st__toggle"
            :title="t('pages.timetableStudio.panel.open')"
            @click="openPanel(panelTab)"
          >
            <i class="bi bi-layout-sidebar-inset-reverse" aria-hidden="true"></i>
            <span>{{ t('pages.timetableStudio.panel.open') }}</span>
          </button>
        </div>

        <!-- A generated week on the board: what it is, and the two ways out of it. -->
        <transition name="swap">
          <div v-if="reviewing" class="st__review" role="status">
            <span class="st__review-icon" aria-hidden="true"><i class="bi bi-stars"></i></span>
            <span class="st__review-text">
              <strong>{{
                showing === 'generated'
                  ? t('pages.timetableStudio.review.proposal')
                  : t('pages.timetableStudio.review.current')
              }}</strong>
              <span>{{ reviewSummary }}</span>
            </span>
            <button type="button" class="st__review-btn" @click="openPanel('lab')">
              <i class="bi bi-cpu" aria-hidden="true"></i>
              {{ t('pages.timetableStudio.review.details') }}
            </button>
            <button
              type="button"
              class="st__review-btn st__review-btn--go"
              :disabled="(generating && !generation.active) || !canAccept"
              @click="acceptIntoVersion()"
            >
              <i class="bi bi-box-arrow-in-down" aria-hidden="true"></i>
              {{ t('pages.coordinatorWeeklySchedule.actions.acceptGenerated') }}
            </button>
            <button
              type="button"
              class="st__review-btn"
              :disabled="generating && !generation.active"
              :title="t('pages.timetableStudio.lab.discard')"
              @click="discardGenerated"
            >
              <i class="bi bi-x-lg" aria-hidden="true"></i>
              <span>{{ t('pages.timetableStudio.lab.discard') }}</span>
            </button>
          </div>
        </transition>

        <!-- What the server's check of the unsaved week says, a moment after
             each change (Phase 6, step 6). -->
        <transition name="swap">
          <div
            v-if="checkStrip"
            class="check"
            :class="`is-${checkStrip.tone}`"
            role="status"
            aria-live="polite"
          >
            <i :class="checkStrip.icon" aria-hidden="true"></i>
            <span class="check__text">{{ checkStrip.text }}</span>
            <span v-for="rule in checkStrip.rules" :key="rule.code" class="check__rule">
              {{ rule.text }}
            </span>
            <span
              v-if="checkStrip.delta"
              class="check__delta"
              :class="`is-${checkStrip.delta.tone}`"
            >
              <i :class="checkStrip.delta.icon" aria-hidden="true"></i>
              {{ checkStrip.delta.text }}
            </span>
          </div>
        </transition>

        <!-- The sections whose meetings are not all on the week yet, to drag
             onto it (Phase 6, step 6). -->
        <div ref="unplacedEl">
          <UnplacedPanel
            v-if="canUpdate && versionEditable && !reviewing"
            v-model:open="unplacedOpen"
            :can-place="editable"
            :rows="shownUnplaced"
            :state="requirementsState"
            :proposals="relaxedProposals"
            :day-name="(day) => dayName(day, locale)"
            :room-name="roomNameOf"
            @drag="incoming = $event"
            @place="openPlaceDialog"
            @place-proposal="placeProposal"
            @retry="loadRequirements({ force: true })"
          />
        </div>

        <!-- A week of several colleges read one college, or one department,
             at a time: what is shown, never what is generated or saved. -->
        <BoardColleges
          :colleges="colleges"
          :department="shownDepartment"
          :faculty="shownFaculty"
          :total="scopedSessions.length"
          @update:department="setViewDepartment"
          @update:faculty="setViewFaculty"
        />

        <!-- Whose timetable the board shows: the whole week, a year of a
             department, a teacher or a room — chosen in plain view, stepped
             through with the arrows. -->
        <BoardScope
          v-if="shownSessions.length"
          :focus="focus"
          :groups="explorerGroups"
          :total="shownSessions.length"
          @update:focus="setFocus"
        />

        <!-- The week on a ruler of hours: day by day, room by room, teacher
             by teacher or as a calendar; moved by dragging, every move
             weighed as it is made, the best places for the lecture picked
             drawn where they are. -->
        <TimetableBoard
          ref="tableRef"
          :building="buildingByHand && editable"
          :conflict-ids="conflictSet"
          :day-windows="dayWindows"
          :days="days"
          :fresh-ids="freshIds"
          :highlight-ids="highlightIds"
          :hot-suggestion="hotPlace"
          :hover-ids="hoverIds"
          :incoming="editable ? incoming : null"
          :lab-ids="labIds"
          :movable="movable"
          :note-counts="noteCounts"
          :picker="false"
          :predict="predictFor"
          :predict-incoming="predictIncoming"
          :predict-room="predictRoomFor"
          :problem-titles="problemTitles"
          :rooms="allRooms"
          :selected-id="selectedId"
          :sessions="boardSessions"
          :slots="timeSlots"
          :step-minutes="stepMinutes"
          :suggestions="smart.places"
          :today="today"
          @add="openAddLecture"
          @move="applyMove"
          @place="placeIncoming"
          @remove="dropLecture"
          @select="selectSession"
          @suggest="moveToPlace"
        >
          <transition name="fade">
            <SolverOverlay
              v-if="generating && generation.active"
              :algorithm="generation.algorithm || selectedAlgorithm"
              :can-stop="Boolean(activeJob)"
              :cols="days.length"
              :progress="Number(generation.progress) || 0"
              :rows="timeSlots.length"
              :queue-position="Number(generation.queuePosition) || 0"
              :started-at="activeJob?.startedAt || generationStartedAt"
              :status="generation.status"
              :stopping="stoppingGeneration"
              :phase="generation.phase || ''"
              :best="generation.best ?? null"
              :engine="generation.engine || null"
              @stop="askStop = true"
            />
            <div v-else-if="!initialized" class="board-loading" role="status">
              <span class="board-loading__spinner" aria-hidden="true"></span>
              {{ t('pages.coordinatorWeeklySchedule.board.loading') }}
            </div>
            <!-- Not while the week is being laid out by hand: it would cover
                 the very table a lecture is being added to. -->
            <BoardEmpty
              v-else-if="!shownSessions.length && !buildingByHand"
              :can-generate="canRunGeneration"
              @generate="runGenerate"
            />
          </transition>
        </TimetableBoard>

        <p class="st__foot" :class="{ 'is-building': buildingByHand && !reviewing }">
          <i
            :class="
              reviewing ? 'bi bi-eye' : buildingByHand ? 'bi bi-pencil-square' : 'bi bi-hand-index'
            "
            aria-hidden="true"
          ></i>
          {{
            reviewing
              ? t('pages.coordinatorWeeklySchedule.grid.reviewHint')
              : buildingByHand
                ? t('pages.coordinatorWeeklySchedule.grid.byHandHint')
                : t('pages.timetableStudio.hint')
          }}
        </p>
      </main>

      <StudioPanel
        v-if="panelShown"
        v-model="panelTab"
        class="st__panel"
        :class="{ 'is-floating': panelFloating }"
        :tabs="panelTabs"
        @close="closePanel"
      >
        <template #lecture>
          <template v-if="selectedSession">
            <SessionInspector
              inline
              :adjustable="editable"
              :clashes="inspectorClashes"
              :day-windows="dayWindows"
              :days="days"
              :details="inspectorDetails"
              :editable="movable"
              :in-conflict="conflictSet.has(selectedSession.id)"
              :predict="predictMove"
              :rules="selectedRules"
              :session="selectedSession"
              :slots="timeSlots"
              :step-minutes="stepMinutes"
              :students="lectureStudents"
              :students-loading="studentsLoading"
              @close="selectedId = ''"
              @focus="focusOn"
              @lock="lockSelected"
              @move="moveSelected"
              @resize="resizeSelected"
              @weeks="weeksSelected"
            >
              <!-- Right under what is wrong with it: where it could go instead. -->
              <template #assist>
                <SmartPlaces
                  v-if="movable && !selectedSession.is_locked"
                  :day-name="(day) => dayName(day, locale)"
                  :hot="hotPlace"
                  :movable="movable"
                  :open="smart.open"
                  :places="smart.places"
                  @hover="hotPlace = $event"
                  @pick="moveToPlace"
                />
              </template>
            </SessionInspector>
          </template>
          <div v-else class="st__pick">
            <span class="st__pick-art" aria-hidden="true"
              ><i class="bi bi-hand-index-thumb"></i
            ></span>
            <p>{{ t('pages.timetableStudio.panel.pickLecture') }}</p>
          </div>
        </template>

        <template #conflicts>
          <ConflictCenter
            :busy="repairing"
            :can-decide="canDecideConflicts"
            :can-fix="canFixConflict"
            :checking="serverCheck.state === 'checking'"
            :day-name="(day) => dayName(day, locale)"
            :describe-fix="describeFix"
            :editable="editable"
            :fixing="fixingKey"
            :ignore="setConflictAside"
            :items="conflictItems"
            :restore="bringConflictBack"
            :suggest="suggestFixes"
            @apply="applySuggestion"
            @fix="fixConflict"
            @fix-all="fixIssues"
            @reveal="revealLecture"
          />
        </template>

        <template #analytics>
          <StudioAnalytics
            :day-loads="studioDays"
            :days="days"
            :heat="studioHeat"
            :names="conflictNames"
            :quality="serverQuality"
            :rooms="studioRooms"
            :score="studioScore"
            :teachers="studioTeachers"
          />
        </template>

        <template #lab>
          <AlgorithmLab
            v-model:algorithm="selectedAlgorithm"
            v-model:showing="showing"
            v-model:mode="generationMode"
            v-model:relax="relaxRule"
            :accept-label="t('pages.coordinatorWeeklySchedule.actions.acceptGenerated')"
            :algorithm-used="usedAlgorithm"
            :busy="generating && !generation.active"
            :can-accept="canAccept"
            :can-generate="canGenerate"
            :can-run="canRunGeneration"
            :can-stop="Boolean(activeJob)"
            :failure="labFailure"
            :generating="generating"
            :meta="generatedDraft?.meta ?? {}"
            :metrics="reviewMetrics"
            :placed-count="generatedDraft?.sessions?.length ?? 0"
            :progress="Number(generation.progress) || 0"
            :queue-position="Number(generation.queuePosition) || 0"
            :reviewing="reviewing"
            :started-at="activeJob?.startedAt || generationStartedAt"
            :status="generation.status || ''"
            :stopping="stoppingGeneration"
            :best="generation.best ?? null"
            :check="preRunCheck"
            :check-stale="checkStale"
            :current-job-id="reviewing ? lastGenerationStats?.jobId || '' : ''"
            :day-name="(day) => dayName(day, locale)"
            :department-id="scopeDepartmentId"
            :engine="generation.engine || null"
            :faculty-id="scopeFacultyId"
            :history="runHistory"
            :live="generation.live || []"
            :mode-counts="modeCounts"
            :counts-pending="requirementsState !== 'ready'"
            :live-phase="generation.phase || ''"
            :relaxable="relaxableRules"
            :room-name="roomNameOf"
            :course-name="courseNameOf"
            @accept="acceptIntoVersion()"
            @check="runCheck"
            @discard="discardGenerated"
            @open-run="openRunFromHistory"
            @refresh-history="loadRunHistory"
            @retry="retryRelaxed"
            @run="runGenerate"
            @stop="askStop = true"
          >
            <template #scope>
              <div v-if="canScopeByFaculty || canScopeByDepartment" class="scope">
                <label class="scope__label" for="gen-scope">
                  <i class="bi bi-diagram-3" aria-hidden="true"></i>
                  {{ t('pages.coordinatorWeeklySchedule.scope.label') }}
                </label>
                <div class="scope__row">
                  <div v-if="canScopeByFaculty" class="scope__field">
                    <select
                      id="gen-scope"
                      v-model="scopeFacultyId"
                      class="scope__select"
                      :disabled="generating || scopeLocked"
                    >
                      <option value="">
                        {{ t('pages.coordinatorWeeklySchedule.scope.all') }}
                      </option>
                      <option v-for="faculty in faculties" :key="faculty.id" :value="faculty.id">
                        {{ localName(faculty) }}
                      </option>
                    </select>
                    <i class="bi bi-chevron-down scope__chev" aria-hidden="true"></i>
                  </div>
                  <!-- One department of that college, which is the week a
                       department head asks for. -->
                  <div v-if="canScopeByDepartment" class="scope__field">
                    <select
                      id="gen-scope-department"
                      v-model="scopeDepartmentId"
                      class="scope__select"
                      :aria-label="t('pages.coordinatorWeeklySchedule.scope.department')"
                      :disabled="generating"
                    >
                      <option value="">
                        {{ t('pages.coordinatorWeeklySchedule.scope.allDepartments') }}
                      </option>
                      <GroupedOptions :groups="labDepartmentGroups" />
                    </select>
                    <i class="bi bi-chevron-down scope__chev" aria-hidden="true"></i>
                  </div>
                </div>
                <p class="scope__hint">{{ scopeHint }}</p>
              </div>
            </template>
          </AlgorithmLab>
        </template>
      </StudioPanel>
    </div>

    <!-- On a phone: the board, and one sheet over it at a time. -->
    <nav v-if="layout === 'phone'" class="st__dock" :aria-label="t('pages.timetableStudio.dock')">
      <button
        type="button"
        class="st__dock-btn"
        :class="{ 'is-on': explorerOut }"
        :aria-pressed="explorerOut ? 'true' : 'false'"
        @click="toggleExplorerSheet"
      >
        <i class="bi bi-compass" aria-hidden="true"></i>
        <span>{{ t('pages.timetableStudio.explorer.title') }}</span>
      </button>
      <button
        v-for="tab in panelTabs"
        :key="tab.key"
        type="button"
        class="st__dock-btn"
        :class="[{ 'is-on': panelOut && panelTab === tab.key }, tab.tone ? `is-${tab.tone}` : '']"
        :aria-pressed="panelOut && panelTab === tab.key ? 'true' : 'false'"
        @click="togglePanelSheet(tab.key)"
      >
        <i :class="tab.icon" aria-hidden="true"></i>
        <span>{{ tab.label }}</span>
        <small v-if="tab.badge">{{ tab.badge }}</small>
      </button>
    </nav>
  </div>

  <AddLectureDialog
    :courses="offeredCourses"
    :day-windows="dayWindows"
    :days="days"
    :instructors="allInstructors"
    :slots="timeSlots"
    :open="addOpen"
    :rooms="allRooms"
    :sessions="shownSessions"
    :step-minutes="stepMinutes"
    :default-minutes="defaultMeetingMinutes"
    :target="addSlot"
    @cancel="addOpen = false"
    @place="placeLecture"
  />

  <AppConfirmDialog
    :cancel-text="t('pages.coordinatorWeeklySchedule.generation.stopDialog.cancel')"
    :confirm-text="t('pages.coordinatorWeeklySchedule.generation.stopDialog.confirm')"
    :message="t('pages.coordinatorWeeklySchedule.generation.stopDialog.message')"
    :open="askStop && generating"
    :title="t('pages.coordinatorWeeklySchedule.generation.stopDialog.title')"
    @cancel="askStop = false"
    @confirm="confirmStop"
  />

  <DecisionDialog
    :busy="decisions.decision.busy"
    :checking="decisions.decision.checking"
    :checklist="decisions.decision.checklist"
    :error="decisions.decision.error"
    :kind="decisions.decision.kind"
    :open="decisions.decision.open"
    :problems="decisions.decision.problems"
    :version="decisions.decision.version"
    @close="decisions.close"
    @confirm="decisions.confirm"
  />

  <AppSidePanel
    :close-label="t('pages.timetableVersions.actions.close')"
    :eyebrow="version ? versionLabel(version) : ''"
    icon="bi bi-chat-left-text"
    :open="commentsOpen && Boolean(version)"
    :title="t('pages.coordinatorWeeklySchedule.version.commentsTitle')"
    tone="violet"
    @close="commentsOpen = false"
  >
    <p class="comments-hint">{{ t('pages.timetableVersions.comments.hint') }}</p>
    <CommentsThread
      ref="threadRef"
      :busy="comments.busy.value"
      :can-write="Boolean(version?.can?.comment)"
      :comments="comments.comments.value"
      :current-user-id="currentUserId"
      :lecture="commentLecture"
      :loading="comments.loading.value"
      :read-only-note="
        version?.status === 'archived' ? t('pages.timetableVersions.comments.readOnly') : ''
      "
      @add="addComment"
      @focus="focusFromComment"
      @remove="comments.remove"
      @resolve="comments.resolve"
    />
  </AppSidePanel>

  <CommandPalette
    :items="paletteItems"
    :open="paletteOpen"
    @close="paletteOpen = false"
    @pick="runPaletteItem"
  />

  <ExportDialog
    :busy="exportBusy"
    :focus-label="focus ? focusLabel : ''"
    :lists="exportLists"
    :open="exportOpen"
    @close="exportOpen = false"
    @export="runExport"
  />

  <TimetablePrint :sheets="printSheets" :slots="timeSlots" />
</template>

<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { onBeforeRouteLeave, useRoute, useRouter } from 'vue-router'
import { useToast } from 'vue-toastification'
import AppButton from '@/components/common/AppButton.vue'
import AppSidePanel from '@/components/common/AppSidePanel.vue'
import { apiErrorCode, describeApiError } from '@/lib/apiErrors'
import { countKey } from '@/lib/countKey'
import {
  actionError,
  lectureLabel,
  versionLabel,
  versionTitle,
} from '@/features/schedule-versions/lib/versions'
import { useVersionComments } from '@/features/schedule-versions/model/composables/useVersionComments'
import { useVersionDecisions } from '@/features/schedule-versions/model/composables/useVersionDecisions'
import CommentsThread from '@/features/schedule-versions/ui/components/CommentsThread.vue'
import DecisionDialog from '@/features/schedule-versions/ui/components/DecisionDialog.vue'
import {
  cellKey,
  changedPlacements,
  clashesFor,
  courseHue,
  dayName,
  predictDrops,
  sessionsMeet,
  todayValue,
  windowsHold,
} from '@/features/coordinator-schedule/lib/scheduleBoard'
import { axisOf } from '@/features/coordinator-schedule/lib/boardLayout'
import { conflictCount, conflictGroups } from '@/features/coordinator-schedule/lib/conflictCenter'
import { rankPlaces } from '@/features/coordinator-schedule/lib/smartPlacement'
import {
  dayLoads,
  heatGrid,
  openMinutesByDay,
  qualityScore,
  roomUsage,
  scoreTone,
  teacherLoads as weekLoads,
  weeklyMinutes,
} from '@/features/coordinator-schedule/lib/studioMetrics'
import { useTimetableExport } from '@/features/coordinator-schedule/model/composables/useTimetableExport'
import { isLabRoom, isUsableRoom } from '@/features/rooms/lib/roomDirectory'
import { roomsForSection } from '@/features/coordinator-schedule/lib/scheduleRepair'
import { scheduleVersionsService } from '@/features/schedule-versions/api/scheduleVersions.service'
import { useCoordinatorWeeklySchedulePage } from '@/features/coordinator-schedule/model/composables/useCoordinatorWeeklySchedulePage'
import { useLectureStudents } from '@/features/coordinator-schedule/model/composables/useLectureStudents'
import { useScheduleHistory } from '@/features/coordinator-schedule/model/composables/useScheduleHistory'
import AddLectureDialog from '@/features/coordinator-schedule/ui/components/AddLectureDialog.vue'
import BoardEmpty from '@/features/coordinator-schedule/ui/components/BoardEmpty.vue'
import TimetableBoard from '@/features/coordinator-schedule/ui/components/board/TimetableBoard.vue'
import SessionInspector from '@/features/coordinator-schedule/ui/components/SessionInspector.vue'
import SolverOverlay from '@/features/coordinator-schedule/ui/components/SolverOverlay.vue'
import BoardColleges from '@/features/coordinator-schedule/ui/components/board/BoardColleges.vue'
import BoardScope from '@/features/coordinator-schedule/ui/components/board/BoardScope.vue'
import AppConfirmDialog from '@/components/common/AppConfirmDialog.vue'
import GroupedOptions from '@/components/common/GroupedOptions.vue'
import UnplacedPanel from '@/features/coordinator-schedule/ui/components/UnplacedPanel.vue'
import VersionBar from '@/features/coordinator-schedule/ui/components/VersionBar.vue'
import AlgorithmLab from '@/features/coordinator-schedule/ui/studio/AlgorithmLab.vue'
import { RELAXABLE_RULES } from '@/features/coordinator-schedule/lib/relaxRules'
import CommandPalette from '@/features/coordinator-schedule/ui/studio/CommandPalette.vue'
import ConflictCenter from '@/features/coordinator-schedule/ui/studio/ConflictCenter.vue'
import {
  conflictSentence,
  qualityTone,
  suggestionText,
} from '@/features/coordinator-schedule/lib/conflictText'
import ExportDialog from '@/features/coordinator-schedule/ui/studio/ExportDialog.vue'
import TimetablePrint from '@/features/coordinator-schedule/ui/studio/TimetablePrint.vue'
import SmartPlaces from '@/features/coordinator-schedule/ui/studio/SmartPlaces.vue'
import StudioAnalytics from '@/features/coordinator-schedule/ui/studio/StudioAnalytics.vue'
import StudioExplorer from '@/features/coordinator-schedule/ui/studio/StudioExplorer.vue'
import StudioKpis from '@/features/coordinator-schedule/ui/studio/StudioKpis.vue'
import StudioPanel from '@/features/coordinator-schedule/ui/studio/StudioPanel.vue'
import { useWorkWindow } from '@/features/semesters/model/composables/useWorkWindow'
import WindowNotice from '@/features/semesters/ui/components/WindowNotice.vue'
import { useAuthStore } from '@/store/auth.store'
import { useUiStore } from '@/store/ui.store'
import { useOptionGroups } from '@/lib/useOptionGroups'
import { collatorFor, numberFormat } from '@/lib/formats'
import { localName } from '@/lib/names'
import { hoursOf, toMinutes, toTime } from '@/lib/clock'

const { t, te, locale } = useI18n()
const toast = useToast()
const uiStore = useUiStore()
const authStore = useAuthStore()
const route = useRoute()
const router = useRouter()

const {
  saving,
  generating,
  initialized,
  selectedAlgorithm,
  faculties,
  canScopeByFaculty,
  canScopeByDepartment,
  departments,
  allDepartments,
  scopeDepartmentId,
  inScope,
  referenceGaps,
  strandedSessions,
  scopeFacultyId,
  previewOpen,
  editableDraft,
  generatedDraft,
  activeSemester,
  enabledStudyDayValues,
  timeSlots,
  stepMinutes,
  defaultMeetingMinutes,
  dayWindows,
  planStatus,
  hasUnsavedChanges,
  lastGenerationStats,
  lastGenerationFailure,
  activeJob,
  generation,
  canUpdate,
  canGenerate,
  canSubmit,
  canCreateVersion,
  lastSaveError,
  lastSaveFailure,
  version,
  termVersions,
  versionEditable,
  boardTerms,
  switchTerm,
  boardAvailability,
  requirementsState,
  loadRequirements,
  unplaced,
  serverCheck,
  ignoreConflict,
  restoreConflict,
  suggestFixes,
  generationMode,
  relaxRule,
  preRunCheck,
  runHistory,
  relaxedProposals,
  checkBeforeRun,
  loadRunHistory,
  openRun,
  restoreSession,
  setSessionWeeks,
  setSessionLock,
  resizeSession,
  switchVersion,
  startVersion,
  reloadVersion,
  refreshVersion,
  refreshVersions,
  offeredCourses,
  allRooms,
  allInstructors,
  addSession,
  removeSession,
  clearSessions,
  sectionOf,
  roomOf,
  analyzeDraft,
  editableAnalysis,
  moveSession,
  moveGeneratedSession,
  planDraftRepair,
  saveChanges,
  generate,
  stopGeneration,
  stoppingGeneration,
  acceptGenerated,
  cancelPreview,
} = useCoordinatorWeeklySchedulePage()

const { state: timetablingWindow } = useWorkWindow(
  'timetabling',
  computed(() => activeSemester.value?.id ?? ''),
)

const boardEl = ref(null)
const unplacedEl = ref(null)
const tableRef = ref(null)
const searchEl = ref(null)

function formatNumber(value, digits = 0) {
  return numberFormat(locale.value, {
    maximumFractionDigits: digits,
  }).format(value)
}

/** What the chosen scope means, said in the words of the thing chosen. */
const scopeHint = computed(() => {
  const base = 'pages.coordinatorWeeklySchedule.scope'
  // A faculty's version is generated for that faculty alone (Phase 6, step 5).
  if (scopeLocked.value && !scopeDepartmentId.value) {
    return t('pages.coordinatorWeeklySchedule.version.scopeLocked', {
      name: localName(version.value.faculty),
    })
  }
  if (scopeDepartmentId.value) {
    const department = departments.value.find((item) => item.id === scopeDepartmentId.value)
    return t(`${base}.hintDepartment`, { name: localName(department) })
  }
  if (scopeFacultyId.value) return t(`${base}.hintOne`)
  return t(`${base}.hintAll`)
})

/* ---- What the board shows ------------------------------------------------------ */

/** Today, when it is a study day: marked on the board. */
const today = computed(() => {
  const value = todayValue()
  return enabledStudyDayValues.value.includes(value) ? value : ''
})

const days = computed(() =>
  enabledStudyDayValues.value.map((value) => ({ value, label: dayName(value, locale.value) })),
)

const reviewing = computed(() => previewOpen.value && Boolean(generatedDraft.value))
const showing = ref('generated')

/** Every lecture of the week on screen, whatever the scope. */
const allSessions = computed(() => {
  const source =
    reviewing.value && showing.value === 'generated' ? generatedDraft.value : editableDraft.value
  return source?.sessions ?? []
})

// Only the week that was asked for: a schedule built for Informatics has no
// business still being on screen once Business Administration is chosen.
const scopedSessions = computed(() => allSessions.value.filter((session) => inScope(session)))

/* ---- The college, or the department, the board reads ------------------------------------- */

/**
 * A week of several colleges read one college at a time, or one department:
 * what the board, its figures, its problems and its exports show — never what
 * is generated or saved, which the scope above the generator decides. A week
 * generated for the whole institution is so looked at college by college
 * without being thrown away, as changing that scope would.
 */
const viewFaculty = ref('')
const viewDepartment = ref('')
const VIEW_STORE = 'optitime.board.college'

try {
  const saved = JSON.parse(window.localStorage.getItem(VIEW_STORE) || 'null')
  if (saved) {
    viewFaculty.value = `${saved.faculty || ''}`
    viewDepartment.value = `${saved.department || ''}`
  }
} catch {
  // A private window starts on every college.
}

watch([viewFaculty, viewDepartment], ([faculty, department]) => {
  try {
    window.localStorage.setItem(VIEW_STORE, JSON.stringify({ faculty, department }))
  } catch {
    // Kept for this visit only.
  }
})

/** A course's department and college. */
function placeOf(courseId) {
  const department = `${courseIndex.value.get(courseId)?.department_id || ''}`
  return { department, faculty: `${departmentIndex.value.get(department)?.faculty_id || ''}` }
}

/** The week's colleges, each with its departments: how many lectures each holds, how many clash. */
const colleges = computed(() => {
  const byFaculty = new Map()
  for (const session of scopedSessions.value) {
    const { department, faculty } = placeOf(session.course_id)
    if (!faculty) continue
    const clash = conflictSet.value.has(session.id) ? 1 : 0
    const college = byFaculty.get(faculty) ?? {
      id: faculty,
      count: 0,
      conflicts: 0,
      departments: new Map(),
    }
    college.count += 1
    college.conflicts += clash
    const part = college.departments.get(department) ?? { id: department, count: 0, conflicts: 0 }
    part.count += 1
    part.conflicts += clash
    college.departments.set(department, part)
    byFaculty.set(faculty, college)
  }
  const collator = collatorFor(locale.value)
  return [...byFaculty.values()]
    .map((college) => ({
      ...college,
      label: localName(faculties.value.find((item) => `${item.id}` === college.id)) || '—',
      departments: [...college.departments.values()]
        .map((part) => ({ ...part, label: localName(departmentIndex.value.get(part.id)) || '—' }))
        .sort((a, b) => collator.compare(a.label, b.label)),
    }))
    .sort((a, b) => collator.compare(a.label, b.label))
})

/** The college read: the one chosen, while the week still has it. */
const shownFaculty = computed(() =>
  colleges.value.some((college) => college.id === viewFaculty.value) ? viewFaculty.value : '',
)

/** The department read: one of the college's read, or of the week's only college. */
const shownDepartment = computed(() => {
  const college = shownFaculty.value
    ? colleges.value.find((item) => item.id === shownFaculty.value)
    : colleges.value.length === 1
      ? colleges.value[0]
      : null
  return college?.departments.some((part) => part.id === viewDepartment.value)
    ? viewDepartment.value
    : ''
})

/** Whether a course belongs to the college, or the department, read. */
function inViewCourse(courseId) {
  if (!shownFaculty.value && !shownDepartment.value) return true
  const { department, faculty } = placeOf(courseId)
  return shownDepartment.value
    ? department === shownDepartment.value
    : faculty === shownFaculty.value
}

/** The week on screen: the one in scope, read for the college or the department chosen. */
const shownSessions = computed(() =>
  shownFaculty.value || shownDepartment.value
    ? scopedSessions.value.filter((session) => inViewCourse(session.course_id))
    : scopedSessions.value,
)

/** The college, or the department, read, in words ('' for all of the week). */
const viewName = computed(() => {
  if (shownDepartment.value) return localName(departmentIndex.value.get(shownDepartment.value))
  if (shownFaculty.value)
    return colleges.value.find((item) => item.id === shownFaculty.value)?.label
  return ''
})

function setViewFaculty(id) {
  viewFaculty.value = id || ''
  viewDepartment.value = ''
  afterViewChange()
}

function setViewDepartment(id) {
  viewDepartment.value = id || ''
  afterViewChange()
}

/** Back to every college: a lecture asked for from elsewhere may belong to another. */
function clearView() {
  viewFaculty.value = ''
  viewDepartment.value = ''
}

function afterViewChange() {
  hoverValue.value = ''
  // A lecture picked in a college no longer read is let go.
  if (selectedId.value && !shownSessions.value.some((session) => session.id === selectedId.value)) {
    selectedId.value = ''
  }
}

/* ---- The part of the week in focus ----------------------------------------------------- */

/**
 * The studio narrows the board to one part of the week: a year of a department
 * (its students' week), a teacher or a room — `c:<department>|<year>`,
 * `t:<id>` or `r:<id>` — or '' for the whole of it.
 */
const focus = ref('')
/** What is pointed at in the explorer: lit on the board, the rest dimmed. */
const hoverValue = ref('')

const courseIndex = computed(
  () => new Map(offeredCourses.value.map((course) => [course.id, course])),
)

/** A lecture's cohort: its course's department and year. */
function cohortKeyOf(session) {
  const course = courseIndex.value.get(session.course_id)
  if (!course?.department_id) return ''
  return `c:${course.department_id}|${Number(course.level) || ''}`
}

function matchesFocus(session, value) {
  const id = `${value}`.slice(2)
  switch (`${value}`.slice(0, 1)) {
    case 't':
      return `${session.instructor_id}` === id
    case 'r':
      return `${session.room_id}` === id
    case 'c':
      return cohortKeyOf(session) === value
    default:
      return true
  }
}

/** The lectures on the board: the week shown, narrowed to the focus. */
const boardSessions = computed(() =>
  focus.value
    ? shownSessions.value.filter((session) => matchesFocus(session, focus.value))
    : shownSessions.value,
)

const hoverIds = computed(() => {
  if (!hoverValue.value || hoverValue.value === focus.value) return null
  return new Set(
    boardSessions.value
      .filter((session) => matchesFocus(session, hoverValue.value))
      .map((session) => session.id),
  )
})

/* ---- Building the week by hand ------------------------------------------------ */

/**
 * A coordinator who knows their institution often wants to lay the week out
 * themselves rather than correct a generated one. While this is on, an empty
 * cell offers to take a lecture and a placed one offers to give it back; every
 * check the board already runs applies exactly as it does to a generated week.
 */
const buildingByHand = ref(false)
const addOpen = ref(false)
const addSlot = ref({ day: '', start: '', end: '' })

function openAddLecture(slot) {
  if (!canUpdate.value || !versionEditable.value) return
  // A click on a room's row brings the room too.
  addSlot.value = {
    day: slot?.day || '',
    start: slot?.start || '',
    end: '',
    roomId: slot?.roomId || '',
  }
  addOpen.value = true
}

/* ---- What is still to be placed (Phase 6, step 6) -------------------------------------- */

const unplacedOpen = ref(false)
/** A meeting still to place, while it is dragged from the panel onto the week. */
const incoming = ref(null)

// The list follows the term and the scope the board builds.
watch(
  [initialized, () => activeSemester.value?.id, scopeFacultyId, scopeDepartmentId, versionEditable],
  ([ready]) => {
    if (ready && canUpdate.value && versionEditable.value) loadRequirements()
  },
  { immediate: true },
)

/** A meeting chosen in the panel: its course, group, teacher and length set in the dialog. */
function openPlaceDialog(meeting, at = {}) {
  if (!meeting || !canUpdate.value || !versionEditable.value) return
  incoming.value = null
  addSlot.value = {
    day: at.day || '',
    start: at.start || '',
    end: '',
    courseId: meeting.courseId,
    sectionId: meeting.sectionId,
    assignmentId: meeting.sectionInstructorId,
    minutes: meeting.minutes,
  }
  addOpen.value = true
}

/**
 * A room for a meeting dropped on the week: in use, of the kind it needs and
 * seating its section, the smallest such first; free on the board then and
 * not held by another faculty's timetable.
 */
function freeRoomFor(meeting, day, start) {
  const from = toMinutes(start)
  const to = from + (Number(meeting?.minutes) || 0)
  if (!meeting || !Number.isFinite(from) || to <= from) return null
  const probe = { id: '', day, start, end: toTime(to), week_pattern: 'every' }
  const section = { section_type: meeting.requiresLab ? 'lab' : 'room', capacity: meeting.capacity }
  return (
    roomsForSection(section, allRooms.value).find(
      (room) =>
        (Number(room.capacity) || 0) >= (Number(meeting.capacity) || 0) &&
        !allSessions.value.some(
          (session) => session.room_id === room.id && sessionsMeet(probe, session),
        ) &&
        !windowsHold(boardAvailability.value.roomsElsewhere.get(room.id), day, from, to),
    ) ?? null
  )
}

let incomingCache = { key: '', week: null, map: null }

/**
 * What dropping the dragged meeting at a time would do, said while it is
 * there; on a room's row (the rooms' reading), in that room.
 */
function predictIncoming(day, start, roomId = '') {
  const meeting = incoming.value
  if (!meeting) return 'blocked'
  if (incomingCache.key !== meeting.key || incomingCache.week !== allSessions.value) {
    // Its teacher, its length; no room yet, and a day of its own so no cell is its own.
    const probe = {
      id: '__incoming',
      day: '__',
      start: '00:00',
      end: toTime(meeting.minutes),
      instructor_id: meeting.instructorId,
      room_id: '',
      week_pattern: 'every',
    }
    incomingCache = {
      key: meeting.key,
      week: allSessions.value,
      map: predictDrops(
        probe,
        allSessions.value,
        days.value,
        timeSlots.value,
        dayWindows.value,
        boardAvailability.value,
      ),
    }
  }
  const verdict = incomingCache.map.get(cellKey(day, start)) ?? 'blocked'
  if (verdict === 'blocked') return verdict
  if (roomId) {
    const room = roomOf({ room_id: roomId })
    if (!room) return 'blocked'
    const from = toMinutes(start)
    const to = from + (Number(meeting.minutes) || 0)
    const probe = { id: '', day, start, end: toTime(to), week_pattern: 'every' }
    const taken =
      allSessions.value.some(
        (session) => session.room_id === roomId && sessionsMeet(probe, session),
      ) || windowsHold(boardAvailability.value.roomsElsewhere.get(roomId), day, from, to)
    const section = {
      section_type: meeting.requiresLab ? 'lab' : 'room',
      capacity: meeting.capacity,
    }
    return taken || unsuitable(section, room) ? 'clash' : verdict
  }
  // Room enough in the day is not enough: a room has to be free for it too.
  if ((verdict === 'ok' || verdict === 'closed') && !freeRoomFor(meeting, day, start)) {
    return 'clash'
  }
  return verdict
}

/** A meeting dropped on the week: placed there in a free room that fits, or the dialog opened. */
function placeIncoming({ day, start, roomId = '' }) {
  const meeting = incoming.value
  // What the place said while the meeting was over it: a clash is allowed, and said.
  const verdict = meeting ? predictIncoming(day, start, roomId || '') : 'blocked'
  incoming.value = null
  if (!meeting || !editable.value) return
  // Dropped on a room's row it takes that room; anywhere else, a free one that fits.
  const room = roomId ? roomOf({ room_id: roomId }) : freeRoomFor(meeting, day, start)
  if (!room) {
    toast.info(t('pages.coordinatorWeeklySchedule.unplaced.pickRoom'))
    openPlaceDialog(meeting, { day, start })
    return
  }
  const id = addSession({
    sectionInstructorId: meeting.sectionInstructorId,
    sectionId: meeting.sectionId,
    courseId: meeting.courseId,
    instructorId: meeting.instructorId,
    roomId: room.id,
    day,
    start,
    minutes: meeting.minutes,
  })
  if (!id) {
    toast.error(t('pages.coordinatorWeeklySchedule.addLecture.failed'))
    return
  }
  selectedId.value = id
  const where = { room: localName(room) }
  if (verdict === 'clash' || verdict === 'closed') {
    toast.warning(t('pages.coordinatorWeeklySchedule.unplaced.placedClash', where))
  } else {
    toast.success(t('pages.coordinatorWeeklySchedule.unplaced.placed', where))
  }
  nextTick(() => tableRef.value?.reveal(id))
}

function placeLecture(payload) {
  const id = addSession(payload)
  addOpen.value = false
  if (!id) {
    toast.error(t('pages.coordinatorWeeklySchedule.addLecture.failed'))
    return
  }
  selectedId.value = id
  toast.success(t('pages.coordinatorWeeklySchedule.addLecture.placed'))
  nextTick(() => tableRef.value?.reveal(id))
}

function dropLecture(session) {
  if (!session?.id) return
  if (removeSession(session.id)) {
    if (selectedId.value === session.id) selectedId.value = ''
    toast.success(t('pages.coordinatorWeeklySchedule.addLecture.removed'))
  }
}

function clearBoard() {
  if (clearSessions()) toast.success(t('pages.coordinatorWeeklySchedule.addLecture.cleared'))
}

const generatedAnalysis = computed(() =>
  generatedDraft.value ? analyzeDraft(generatedDraft.value) : null,
)
const analysis = computed(() =>
  reviewing.value && showing.value === 'generated' && generatedAnalysis.value
    ? generatedAnalysis.value
    : editableAnalysis.value,
)

/* ---- The server's check of the unsaved week (Phase 6, step 6) ------------------------------ */

/** A rule the server holds, as one lecture breaks it, in words. */
function ruleText(code) {
  // A rule set for one teacher, room, course or department (`scoped.<rule>`).
  if (`${code}`.startsWith('scoped.')) return t('pages.coordinatorWeeklySchedule.rules.scoped')
  const key = `pages.coordinatorWeeklySchedule.rules.${code}`
  return te(key) ? t(key) : t('pages.coordinatorWeeklySchedule.rules.other')
}

/** How many times the week breaks a rule, in words: the publish dialog's own sentences. */
function breakdownText(code, count) {
  const base = 'pages.coordinatorWeeklySchedule.publishDialog.problems.reasons'
  const key = `${code}`.startsWith('scoped.') ? `${base}.scoped` : `${base}.${code}`
  return t(te(key) ? key : `${base}.other`, { count })
}

/** The lectures the server found a rule broken by, while the board shows the week it checked. */
const serverRules = computed(() =>
  reviewing.value && showing.value === 'generated' ? {} : (serverCheck.value.lectures ?? {}),
)

/** What the server found wrong with each lecture, in words, said where the lecture is marked. */
const problemTitles = computed(() => {
  const titles = new Map()
  for (const [id, codes] of Object.entries(serverRules.value)) {
    titles.set(id, (Array.isArray(codes) ? codes : []).map(ruleText).join(' · '))
  }
  return titles
})

const selectedRules = computed(() => {
  const codes = serverRules.value[selectedId.value]
  return (Array.isArray(codes) ? codes : []).map((code) => ({ code, text: ruleText(code) }))
})

/** The strip above the table: checking, nothing wrong, or what is wrong; and the wishes' change. */
const checkStrip = computed(() => {
  const check = serverCheck.value
  if (reviewing.value || !editable.value || check.state === 'idle') return null
  const base = 'pages.coordinatorWeeklySchedule.check'
  const delta =
    check.state === 'ready' && check.softDelta
      ? check.softDelta < 0
        ? {
            tone: 'good',
            icon: 'bi bi-graph-up-arrow',
            text: t(`${base}.better`, { amount: formatNumber(Math.abs(check.softDelta), 1) }),
          }
        : {
            tone: 'bad',
            icon: 'bi bi-graph-down-arrow',
            text: t(`${base}.worse`, { amount: formatNumber(check.softDelta, 1) }),
          }
      : null
  if (check.state === 'checking') {
    return {
      tone: 'busy',
      icon: 'bi bi-arrow-repeat check__spin',
      text: t(`${base}.checking`),
      rules: [],
      delta: null,
    }
  }
  if (check.state === 'failed') {
    return {
      tone: 'muted',
      icon: 'bi bi-cloud-slash',
      text: t(`${base}.failed`),
      rules: [],
      delta: null,
    }
  }
  if (!check.hardCount) {
    return { tone: 'good', icon: 'bi bi-shield-check', text: t(`${base}.clean`), rules: [], delta }
  }
  return {
    tone: 'bad',
    icon: 'bi bi-shield-exclamation',
    text: t(countKey(`${base}.problems`, check.hardCount), { count: check.hardCount }),
    rules: Object.entries(check.breakdown ?? {})
      .filter(([, count]) => Number(count) > 0)
      .map(([code, count]) => ({ code, text: breakdownText(code, Number(count)) })),
    delta,
  }
})

const conflictSet = computed(
  () => new Set([...analysis.value.conflictIds, ...Object.keys(serverRules.value)]),
)

const editable = computed(
  () => canUpdate.value && !reviewing.value && !generating.value && versionEditable.value,
)

/**
 * Whether lectures can be dragged. A generated week is a proposal and can be
 * adjusted before it is accepted, not only after: moving a lecture there moves
 * it in the proposal.
 */
const movable = computed(() => {
  if (!canUpdate.value || generating.value) return false
  if (reviewing.value) return showing.value === 'generated'
  return versionEditable.value
})

const labIds = computed(
  () =>
    new Set(
      shownSessions.value
        .filter((session) => sectionOf(session)?.section_type === 'lab')
        .map((s) => s.id),
    ),
)

// While reviewing, sessions placed differently from the current draft wear a "New" badge.
const freshIds = computed(() =>
  reviewing.value && showing.value === 'generated'
    ? changedPlacements(generatedDraft.value.sessions, editableDraft.value.sessions)
    : new Set(),
)

/* ---- Numbers ------------------------------------------------------------------------ */

function instructorBalance(sessions) {
  const loads = new Map()
  for (const session of sessions)
    loads.set(session.instructor_id, (loads.get(session.instructor_id) ?? 0) + 1)
  const values = [...loads.values()]
  if (!values.length) return 100
  return Math.max(0, 100 - (Math.max(...values) - Math.min(...values)) * 10)
}

const stats = computed(() => {
  const sessions = shownSessions.value
  const conflicted = sessions.filter((session) => conflictSet.value.has(session.id)).length
  return {
    sessions: sessions.length,
    rooms: new Set(sessions.map((session) => session.room_id).filter(Boolean)).size,
    instructors: new Set(sessions.map((session) => session.instructor_id).filter(Boolean)).size,
    conflicted,
    conflictFree: sessions.length
      ? Math.round(((sessions.length - conflicted) / sessions.length) * 100)
      : 100,
    balance: instructorBalance(sessions),
  }
})

const statusKey = computed(() => {
  if (reviewing.value) return 'reviewing'
  if (version.value) return version.value.status
  return planStatus.value === 'published' ? 'published' : 'draft'
})

/* ---- Filters ---------------------------------------------------------------------------- */

const query = ref('')
const conflictsOnly = ref(false)

/** Lectures that match the search and the clash filter; null means "no filter, show all". */
const highlightIds = computed(() => {
  const needle = query.value.trim().toLowerCase()
  if (!needle && !conflictsOnly.value) return null
  const ids = new Set()
  for (const session of boardSessions.value) {
    if (conflictsOnly.value && !conflictSet.value.has(session.id)) continue
    if (
      needle &&
      ![
        session.course_code,
        session.course_name,
        session.section_name,
        session.instructor_name,
        session.room_name,
      ].some((value) => `${value || ''}`.toLowerCase().includes(needle))
    ) {
      continue
    }
    ids.add(session.id)
  }
  return ids
})

function clearLens() {
  query.value = ''
  conflictsOnly.value = false
}

/* ---- Selection and inspector ------------------------------------------------------------ */

const selectedId = ref('')
const selectedSession = computed(
  () => shownSessions.value.find((session) => session.id === selectedId.value) ?? null,
)
const { students: lectureStudents, loading: studentsLoading } = useLectureStudents(
  () => version.value?.id ?? '',
  () => (selectedId.value ? selectedSession.value : null),
)

function selectSession(session) {
  selectedId.value = selectedId.value === session.id ? '' : session.id
  if (selectedId.value) openPanel('lecture')
}

const inspectorDetails = computed(() => {
  const session = selectedSession.value
  if (!session) return {}
  const section = sectionOf(session)
  const room = roomOf(session)
  return {
    hue: courseHue(session.course_code || session.course_id),
    dayLabel: dayName(session.day, locale.value),
    sectionName: section?.section_name ?? '',
    sectionType: section?.section_type ?? '',
    sectionCapacity: Number(section?.capacity) || 0,
    roomCapacity: Number(room?.capacity) || 0,
  }
})

// A room or a teacher can be double-booked by a lecture of another department,
// so clashes are looked for across the whole week, not only the part on screen.
const inspectorClashes = computed(() => clashesFor(selectedSession.value, allSessions.value))

/**
 * Where one lecture could go, worked out once per lecture and week rather than
 * on every movement of the mouse while it is being dragged.
 */
let dropCache = { id: '', week: null, map: null }

function dropsFor(session) {
  if (dropCache.id === session.id && dropCache.week === allSessions.value && dropCache.map) {
    return dropCache.map
  }
  const map = predictDrops(
    session,
    allSessions.value,
    days.value,
    timeSlots.value,
    dayWindows.value,
    boardAvailability.value,
  )
  dropCache = { id: session.id, week: allSessions.value, map }
  return map
}

function predictFor(id, day, start) {
  const session = allSessions.value.find((item) => item.id === id)
  // A locked lecture stays where it is (Phase 6, step 6).
  if (!session || session.is_locked) return 'blocked'
  return dropsFor(session).get(cellKey(day, start)) ?? 'blocked'
}

/** Whether a room does not suit a section: a lab for a lab, seats enough. */
function unsuitable(section, room) {
  if (!section || !room) return false
  if (section.section_type === 'lab' && !isLabRoom(room)) return true
  return (Number(room.capacity) || 0) < (Number(section.capacity) || 0)
}

/**
 * What moving a lecture to another room, at a time, would do (the rooms'
 * reading of the board): the board's own checks with that room, and whether
 * the room suits its section.
 */
function predictRoomFor(id, day, start, roomId) {
  const session = allSessions.value.find((item) => item.id === id)
  const room = roomOf({ room_id: roomId })
  if (!session || session.is_locked || !room || !roomOpenTo(room, session)) return 'blocked'
  // A day of its own, so no cell is taken for where it is now.
  const probe = { ...session, room_id: roomId, day: '__' }
  const verdict =
    predictDrops(
      probe,
      allSessions.value,
      [{ value: day }],
      timeSlots.value,
      dayWindows.value,
      boardAvailability.value,
    ).get(cellKey(day, start)) ?? 'blocked'
  if (verdict === 'blocked') return verdict
  return unsuitable(sectionOf(session), room) ? 'clash' : verdict
}

function predictMove(day, start) {
  const session = selectedSession.value
  if (!session) return 'self'
  return predictFor(session.id, day, start)
}

/** The inspector's "only this": the lecture's teacher's or room's week, or its course lit. */
function focusOn(kind) {
  const session = selectedSession.value
  if (!session) return
  clearLens()
  if (kind === 'instructor' && session.instructor_id) setFocus(`t:${session.instructor_id}`)
  else if (kind === 'room' && session.room_id) setFocus(`r:${session.room_id}`)
  else query.value = session.course_code || session.course_name
  nextTick(() => tableRef.value?.reveal(session.id))
}

/* ---- Editing with undo / redo -------------------------------------------------------------- */

// Moves, and a lecture's length, weeks and lock (Phase 6, step 6), undone and redone alike.
const history = useScheduleHistory((id, fields) => restoreSession(id, fields))

/** Moves a lecture of the working week (to another room too) and remembers it, so Ctrl+Z can undo it. */
function moveAndRecord(id, day, start, roomId = null) {
  const session = editableDraft.value.sessions.find((item) => item.id === id)
  if (!session) return false
  const from = { day: session.day, start: session.start, room_id: session.room_id }
  if (!moveSession(id, day, start, roomId)) return false
  history.record({ id, from, to: { day, start, room_id: roomId || session.room_id } })
  return true
}

/** Moves a lecture of the week shown (to another room too); whether it moved. */
function applyMove({ id, day, start, roomId = null }) {
  if (!movable.value) return false
  const session = allSessions.value.find((item) => item.id === id)
  if (session?.is_locked) {
    toast.info(t('pages.coordinatorWeeklySchedule.inspector.lockedNoMove'))
    return false
  }
  const toRoom = roomId && roomId !== session?.room_id ? roomId : null
  const verdict = toRoom ? predictRoomFor(id, day, start, toRoom) : predictFor(id, day, start)

  // Adjusting a proposal moves it in the proposal: nothing is saved until the
  // week is accepted, and there is no history to undo there.
  const moved = reviewing.value
    ? moveGeneratedSession(id, day, start, toRoom)
    : moveAndRecord(id, day, start, toRoom)

  if (!moved) {
    // It would have run past the end of the day or into a break at its own length.
    toast.warning(t('pages.coordinatorWeeklySchedule.toasts.moveNoRoom'))
    return false
  }
  // Allowed, and marked in red on the table, but said out loud as well.
  if (verdict === 'clash')
    toast.warning(t('pages.coordinatorWeeklySchedule.board.table.movedIntoClash'))
  nextTick(() => tableRef.value?.reveal(id))
  return true
}

/* ---- Clearing the clashes the board can clear ------------------------------------------ */

const repairing = ref(false)

/**
 * Moves lectures out of every clash that moving can settle: a double-booked
 * room or teacher, a lecture on a blocked slot, a lab outside a lab. Nothing is
 * deleted, and each move is recorded, so Ctrl+Z still walks it back. Lectures
 * whose course, section or teacher no longer holds cannot be repaired here and
 * are reported instead.
 */
function fixIssues() {
  if (!editable.value || repairing.value) return
  repairing.value = true
  try {
    const { moves, unresolved } = planDraftRepair()
    let applied = 0
    for (const move of moves) {
      const session = editableDraft.value.sessions.find((item) => item.id === move.id)
      if (!session) continue
      const from = { day: session.day, start: session.start, room_id: session.room_id }
      if (!moveSession(move.id, move.to.day, move.to.start, move.to.room_id)) continue
      history.record({ id: move.id, from, to: { ...move.to } })
      applied += 1
    }

    const base = 'pages.coordinatorWeeklySchedule.toasts'
    const left = unresolved.length
    if (applied && left) toast.info(t(`${base}.repairPartial`, { count: applied, left }))
    else if (applied) toast.success(t(`${base}.repairDone`, { count: applied }))
    else if (left) toast.warning(t(`${base}.repairStuck`, { count: left }))
    else toast.info(t(`${base}.repairNothing`))
  } finally {
    repairing.value = false
  }
}

function moveSelected({ day, start }) {
  if (!selectedSession.value) return
  applyMove({ id: selectedSession.value.id, day, start })
}

/* ---- A lecture's length, weeks and lock (Phase 6, step 6) ---------------------------------- */

/** Records a change of the chosen lecture, so Ctrl+Z puts it back. */
function changeSelected(change, fields) {
  const session = selectedSession.value
  if (!session || !editable.value) return false
  const before = Object.fromEntries(Object.keys(fields).map((key) => [key, session[key]]))
  if (!change(session.id)) return false
  const after = editableDraft.value.sessions.find((item) => item.id === session.id)
  history.record({
    id: session.id,
    from: before,
    to: Object.fromEntries(Object.keys(fields).map((key) => [key, after?.[key]])),
  })
  return true
}

function resizeSelected(minutes) {
  if (!changeSelected((id) => resizeSession(id, minutes), { end: true })) {
    toast.warning(t('pages.coordinatorWeeklySchedule.toasts.resizeNoRoom'))
  }
}

function weeksSelected(weeks) {
  changeSelected((id) => setSessionWeeks(id, weeks), { week_pattern: true })
}

function lockSelected(locked) {
  if (changeSelected((id) => setSessionLock(id, locked), { is_locked: true })) {
    toast.info(
      t(`pages.coordinatorWeeklySchedule.toasts.${locked ? 'lectureLocked' : 'lectureUnlocked'}`),
    )
  }
}

function undo() {
  if (!editable.value) return
  const entry = history.undo()
  if (entry) nextTick(() => tableRef.value?.reveal(entry.moves?.[0]?.id ?? entry.id))
}

function redo() {
  if (!editable.value) return
  const entry = history.redo()
  if (entry) nextTick(() => tableRef.value?.reveal(entry.moves?.[0]?.id ?? entry.id))
}

/**
 * Saves the board. A lecture placed by hand gets its id from the server, so
 * older history no longer applies; the term's first save makes its first
 * version (Phase 6, step 5).
 *
 * @returns {Promise<boolean>} whether everything on the board is saved
 */
async function save({ quiet = false } = {}) {
  if (!editable.value || saving.value) return false
  if (!hasUnsavedChanges.value) return true
  const saved = await saveChanges()
  if (saved) {
    history.clear()
    if (!quiet) toast.success(t('pages.coordinatorWeeklySchedule.toasts.saved'))
    followVersionInRoute()
    return true
  }
  if (lastSaveError.value === 'stale') {
    offerReload()
    return false
  }
  toast.error(saveFailureText())
  return false
}

/** Why a save was refused, in words: the board's own problems first, then the server's. */
function saveFailureText() {
  if (editableAnalysis.value.errors.length) {
    return t('pages.coordinatorWeeklySchedule.errors.invalidSchedule')
  }
  const failure = lastSaveFailure.value
  if (failure && apiErrorCode(failure)) return describeApiError(failure)
  // The rules the server found broken, in the words the publish dialog uses.
  const reasons = refusalReasons(failure)
  if (reasons.length) {
    return t('pages.coordinatorWeeklySchedule.errors.saveRefused', { reasons: reasons.join(' ') })
  }
  return t('pages.coordinatorWeeklySchedule.errors.saveFailed')
}

/** Each rule a refused save broke, with how often: before the students are seated, and after. */
function refusalReasons(error) {
  const meta = error?.data?.meta ?? {}
  const base = 'pages.coordinatorWeeklySchedule.publishDialog.problems.reasons'
  const counts = new Map()
  for (const source of [meta.hard_breakdown, meta.problems]) {
    for (const [key, value] of Object.entries(source ?? {})) {
      const count = Number(value) || 0
      if (count > 0) counts.set(key, (counts.get(key) ?? 0) + count)
    }
  }
  return [...counts.entries()].map(([key, count]) =>
    te(`${base}.${key}`) ? t(`${base}.${key}`, { count }) : t(`${base}.other`, { count }),
  )
}

/* ---- Generation ------------------------------------------------------------------------------ */

const generationStartedAt = ref(Date.now())

const canRunGeneration = computed(
  () =>
    canGenerate.value && initialized.value && Boolean(activeSemester.value) && !generating.value,
)

const failureMessage = computed(() => {
  const failure = lastGenerationFailure.value
  if (!failure) return ''
  const base = 'pages.coordinatorWeeklySchedule.generation.failed'
  // The lectures locked on the board break a rule among themselves (Phase 6, step 6).
  if (failure.code === 'locked' || failure.code === 'kept') {
    const count = failure.lockedIds?.length || failure.hardViolations || 0
    return t(countKey(`${base}.${failure.code}`, count), { count })
  }
  if (failure.code === 'infeasible') {
    return failure.hardViolations
      ? t(`${base}.infeasible`, { count: failure.hardViolations })
      : t(`${base}.infeasibleGeneric`)
  }
  if (failure.code === 'stopped') return t('pages.coordinatorWeeklySchedule.generation.stopped')
  if (failure.code === 'window') return describeApiError(failure.error)
  return t(`${base}.${['request', 'job', 'timeout'].includes(failure.code) ? failure.code : 'job'}`)
})

/** The last run that gave nothing back, for the lab: why, and what the week lacks. */
const labFailure = computed(() =>
  failureMessage.value
    ? {
        text: failureMessage.value,
        preflight: lastGenerationFailure.value?.preflight ?? [],
        // A run stopped on purpose is a note, not an alarm.
        note: lastGenerationFailure.value?.code === 'stopped',
      }
    : null,
)

/* ---- Stopping a run ------------------------------------------------------------------------- */

const askStop = ref(false)

async function confirmStop() {
  askStop.value = false
  if (await stopGeneration()) {
    toast.info(t('pages.coordinatorWeeklySchedule.generation.stoppedToast'))
  }
}

/** The algorithm that built the week under review, as the lab names it. */
const usedAlgorithm = computed(() => {
  const value =
    lastGenerationStats.value?.algorithm || generation.value?.algorithm || selectedAlgorithm.value
  return ['hybrid', 'genetic', 'backtracking'].includes(value) ? value : ''
})

/* ---- What a run builds, the check before it, and the runs before (Phase 6, step 7) ---- */

/** The lectures of the run's college caught in a clash, not locked: what 'only what is wrong' builds again. */
const conflictIdsInScope = computed(() => {
  const out = new Set()
  for (const session of editableDraft.value?.sessions ?? []) {
    if (!session.is_locked && inScope(session) && conflictSet.value.has(`${session.id}`)) {
      out.add(`${session.id}`)
    }
  }
  return out
})

/** How many lectures each choice of what to build would place. */
const modeCounts = computed(() => {
  const missing = (unplaced.value ?? []).reduce((sum, row) => sum + (row.missing?.length ?? 0), 0)
  const placed = (editableDraft.value?.sessions ?? []).filter(
    (session) => inScope(session) && !session.is_locked,
  ).length
  return {
    all: placed + missing,
    missing,
    conflicts: conflictIdsInScope.value.size + missing,
  }
})

/** The hard rules a run may let bend: the walls the last check found, else every one that may. */
const relaxableRules = computed(() =>
  Array.isArray(preRunCheck.value?.data?.rules?.relaxable)
    ? preRunCheck.value.data.rules.relaxable
    : RELAXABLE_RULES,
)

/** The choices a check answers for, to tell when it was made for others. */
const choiceKey = computed(() =>
  JSON.stringify([
    scopeFacultyId.value,
    scopeDepartmentId.value,
    generationMode.value,
    relaxRule.value,
  ]),
)
const checkedFor = ref('')
const checkStale = computed(
  () => Boolean(preRunCheck.value?.data) && checkedFor.value !== choiceKey.value,
)

async function runCheck() {
  if (!canGenerate.value || !activeSemester.value) return
  checkedFor.value = choiceKey.value
  await checkBeforeRun({
    mode: generationMode.value,
    relax: relaxRule.value,
    conflictIds: conflictIdsInScope.value,
  })
}

/** The same run again, letting one rule bend: the week under review, if any, is let go first. */
async function retryRelaxed(rule) {
  if (!rule || generating.value) return
  relaxRule.value = rule
  if (reviewing.value) discardGenerated()
  await runGenerate()
}

/** A run of the reader's opened again for review, its week on the board as the proposal it was. */
async function openRunFromHistory(run) {
  if (generating.value || !run?.has_result) return
  if (reviewing.value) discardGenerated()
  if (await openRun(run)) {
    showing.value = 'generated'
    openPanel('lab')
  } else {
    toast.error(t('pages.timetableStudio.lab.history.openFailed'))
  }
}

/** A lecture placed where the relaxed run put it, now that what forced the bend may be settled. */
function placeProposal(proposal) {
  if (!editable.value || !proposal) return
  const id = addSession({
    sectionInstructorId: proposal.section_instructor_id,
    sectionId: proposal.course_section_id,
    courseId: proposal.course_id,
    instructorId: proposal.instructor_id,
    roomId: proposal.room_id,
    day: proposal.day,
    start: proposal.start,
    end: proposal.end,
    weeks: proposal.week_pattern || 'every',
  })
  if (!id) {
    toast.error(t('pages.coordinatorWeeklySchedule.addLecture.failed'))
    return
  }
  selectedId.value = id
  toast.info(t('pages.coordinatorWeeklySchedule.unplaced.placedProposal'))
  nextTick(() => tableRef.value?.reveal(id))
}

/** A course's name in the reader's language: the generator sends one language only. */
function courseNameOf(row) {
  return localName(courseIndex.value.get(row?.course_id)) || row?.course_name || ''
}

function roomNameOf(id) {
  const room = roomOf({ room_id: id })
  return room ? localName(room) || '—' : '—'
}

// The reader's runs for the term, once the board knows the term.
watch(
  () => (canGenerate.value ? activeSemester.value?.id : ''),
  (id) => {
    if (id) void loadRunHistory()
  },
  { immediate: true },
)

async function runGenerate() {
  if (!canRunGeneration.value) return
  selectedId.value = ''
  generationStartedAt.value = Date.now()
  // The lab follows the run: its progress, then the week it hands back or why
  // there is none. A panel drawn over the board steps aside instead, so that
  // nothing covers the run's progress there, and comes back only to say why
  // no week came: a week that came is on the board, with its own bar.
  if (panelFloating.value) closePanel()
  else openPanel('lab')
  const { produced } = await generate({ conflictIds: conflictIdsInScope.value })
  if (!panelFloating.value || !produced) openPanel('lab')
  if (produced) showing.value = 'generated'
}

function discardGenerated() {
  cancelPreview()
  showing.value = 'generated'
}

// Intl unit formatting gives "4.2 sec" / "4.2 ث" rather than a hard-coded suffix.
function formatDuration(ms) {
  const unit = (value, name, digits = 0) =>
    numberFormat(locale.value, {
      style: 'unit',
      unit: name,
      unitDisplay: 'short',
      maximumFractionDigits: digits,
    }).format(value)
  const seconds = Math.max(0, ms) / 1000
  if (seconds < 60) return unit(seconds, 'second', 1)
  return `${unit(Math.floor(seconds / 60), 'minute')} ${unit(Math.round(seconds % 60), 'second')}`
}

const reviewMetrics = computed(() => {
  const meta = generatedDraft.value?.meta ?? {}
  const label = (key) => t(`pages.coordinatorWeeklySchedule.review.metrics.${key}`)
  const rows = [
    {
      key: 'algorithm',
      label: label('algorithm'),
      value: t(`pages.timetableStudio.lab.algorithms.${usedAlgorithm.value || 'hybrid'}`),
    },
    lastGenerationStats.value && {
      key: 'duration',
      label: label('duration'),
      value: formatDuration(lastGenerationStats.value.durationMs),
      icon: 'bi bi-stopwatch',
    },
    {
      key: 'sessions',
      label: label('sessions'),
      value: formatNumber(generatedDraft.value?.sessions?.length ?? 0),
    },
    {
      key: 'changes',
      label: label('changes'),
      value: formatNumber(
        changedPlacements(generatedDraft.value?.sessions, editableDraft.value?.sessions).size,
      ),
    },
    meta.hard_violations !== undefined && {
      key: 'hardViolations',
      label: label('hardViolations'),
      value: formatNumber(Number(meta.hard_violations) || 0),
      tone: Number(meta.hard_violations) ? 'bad' : 'good',
      icon: Number(meta.hard_violations) ? 'bi bi-x-octagon-fill' : 'bi bi-check-circle-fill',
    },
    meta.soft_penalty !== undefined && {
      key: 'softPenalty',
      label: label('softPenalty'),
      value: formatNumber(Number(meta.soft_penalty) || 0, 2),
    },
    meta.fitness !== undefined && {
      key: 'fitness',
      label: label('fitness'),
      value: formatNumber(Number(meta.fitness) || 0, 3),
    },
    meta.generations !== undefined && {
      key: 'generations',
      label: label('generations'),
      value: formatNumber(Number(meta.generations) || 0),
    },
    meta.backtracks !== undefined && {
      key: 'backtracks',
      label: label('backtracks'),
      value: formatNumber(Number(meta.backtracks) || 0),
    },
    meta.recursive_steps !== undefined && {
      key: 'recursiveSteps',
      label: label('recursiveSteps'),
      value: formatNumber(Number(meta.recursive_steps) || 0),
    },
  ]
  return rows.filter(Boolean)
})

/* ---- The version on the board (Phase 6, step 5) ------------------------------------------------------- */

const versionBusy = ref(false)
const currentUserId = computed(() => String(authStore.user?.id ?? ''))

/** The version's faculty decides the week generated: its scope is not chosen. */
const scopeLocked = computed(() => Boolean(version.value?.faculty))

/** A generated week can be taken into a version: the one on the board, or a new draft. */
const canAccept = computed(
  () => canUpdate.value && (versionEditable.value || canCreateVersion.value),
)

/** A version is sent for approval once it has lectures; unsaved changes are saved first. */
const canAskSubmit = computed(() => {
  if (reviewing.value || generating.value || saving.value) return false
  if (!editableDraft.value.sessions.length) return false
  if (version.value) return Boolean(version.value.can?.submit)
  return versionEditable.value && hasUnsavedChanges.value
})

/** The address follows the version on the board, so a reload or a shared link opens it. */
function followVersionInRoute() {
  const id = version.value?.id
  if (!id || route.query.version === id) return
  const query = { ...route.query, version: id }
  delete query.lecture
  router.replace({ query })
}

function leaveUnsaved() {
  return (
    !hasUnsavedChanges.value ||
    window.confirm(t('pages.coordinatorWeeklySchedule.version.unsavedSwitch'))
  )
}

/**
 * Another term on the board (Phase 6, step 6): its versions, its courses and
 * its teachers' closed hours. The address follows it.
 */
async function changeTerm(id, { versionId = '' } = {}) {
  if (!id || id === activeSemester.value?.id || generating.value) return
  if (!leaveUnsaved()) return
  versionBusy.value = true
  try {
    await switchTerm(id, { versionId })
    history.clear()
    selectedId.value = ''
    incoming.value = null
    const query = { ...route.query, term: id }
    delete query.lecture
    if (version.value?.id) query.version = version.value.id
    else delete query.version
    router.replace({ query })
  } catch (error) {
    toast.error(actionError(error, 'load'))
  } finally {
    versionBusy.value = false
  }
}

async function changeVersion(id) {
  if (!id || id === version.value?.id) return
  if (!leaveUnsaved()) {
    // The switcher goes back to the version still on the board.
    followVersionInRoute()
    return
  }
  versionBusy.value = true
  try {
    await switchVersion(id)
    history.clear()
    selectedId.value = ''
    followVersionInRoute()
    focusAskedLecture()
  } catch (error) {
    toast.error(actionError(error, 'load'))
  } finally {
    versionBusy.value = false
  }
}

/** A new draft on the board: empty, or a copy of the version shown. */
async function newVersion(copy = false) {
  if (!leaveUnsaved()) return
  versionBusy.value = true
  try {
    const created = await startVersion({ copy })
    if (!created) return
    history.clear()
    selectedId.value = ''
    followVersionInRoute()
    toast.success(
      t(`pages.timetableVersions.toasts.${copy ? 'cloned' : 'created'}`, {
        name: versionTitle(created),
      }),
    )
  } catch (error) {
    toast.error(actionError(error, 'create'))
  } finally {
    versionBusy.value = false
  }
}

/** The version changed somewhere else since the board read it: read it again, if wanted. */
async function offerReload() {
  if (!window.confirm(t('pages.coordinatorWeeklySchedule.version.staleReload'))) return
  versionBusy.value = true
  try {
    await reloadVersion()
    history.clear()
    selectedId.value = ''
  } catch (error) {
    toast.error(actionError(error, 'load'))
  } finally {
    versionBusy.value = false
  }
}

/** Submitting: what is on the board is saved first, then the checklist runs in the dialog. */
async function askSubmit() {
  if (!canAskSubmit.value) return
  if (!(await save({ quiet: true }))) return
  followVersionInRoute()
  if (!version.value?.can?.submit) return
  decisions.ask('submit', version.value)
}

/** A generated week, taken into the version on the board, or into a new draft. */
async function acceptIntoVersion() {
  if (!canAccept.value) return
  const ok = await acceptGenerated()
  if (!ok) {
    if (lastSaveError.value === 'stale') {
      offerReload()
      return
    }
    toast.error(saveFailureText())
    return
  }
  history.clear()
  showing.value = 'generated'
  followVersionInRoute()
  toast.success(
    t('pages.coordinatorWeeklySchedule.version.accepted', { name: versionTitle(version.value) }),
  )
}

const decisions = useVersionDecisions({
  async onDone() {
    await Promise.all([refreshVersion(), refreshVersions()])
    history.clear()
  },
})

/* ---- Its comments ---------------------------------------------------------------------------------------- */

const commentsOpen = ref(false)
const threadRef = ref(null)

const comments = useVersionComments(() => version.value?.id ?? '', {
  onChange(delta) {
    if (version.value) {
      version.value = {
        ...version.value,
        open_comments: Math.max(0, (version.value.open_comments || 0) + delta),
      }
    }
  },
})

watch(
  () => version.value?.id,
  (id) => {
    comments.reset()
    if (id) comments.load()
    // A version asked for in the address is the one to open, not to overwrite.
    if (!route.query.version) followVersionInRoute()
  },
  { immediate: true },
)

/** Open comments by lecture, marked on the table. */
const noteCounts = computed(() => {
  const counts = new Map()
  for (const comment of comments.comments.value) {
    if (comment.resolved || !comment.lecture?.id) continue
    counts.set(comment.lecture.id, (counts.get(comment.lecture.id) ?? 0) + 1)
  }
  return counts
})

/** The lecture chosen on the board, which a new comment can be pinned to. */
const commentLecture = computed(() => {
  const session = selectedSession.value
  if (!session) return null
  return {
    id: session.id,
    label: lectureLabel(
      {
        course_code: session.course_code,
        section_name: session.section_name,
        day: session.day,
        start: session.start,
        end: session.end,
      },
      locale.value,
    ),
  }
})

async function addComment(payload) {
  if (await comments.add(payload)) threadRef.value?.clear()
}

/** A pinned comment's lecture, chosen on the board and brought into view. */
function focusFromComment(lectureId) {
  if (!lectureId) return
  commentsOpen.value = false
  if (!shownSessions.value.some((session) => session.id === lectureId)) {
    clearView()
    clearLens()
  }
  selectedId.value = lectureId
  nextTick(() => tableRef.value?.reveal(lectureId))
}

/** The lecture a link asked for (a comment on the versions page), once the board has it. */
function focusAskedLecture() {
  const asked = String(route.query.lecture ?? '')
  if (!asked || !allSessions.value.some((session) => session.id === asked)) return
  if (!shownSessions.value.some((session) => session.id === asked)) clearView()
  selectedId.value = asked
  nextTick(() => tableRef.value?.reveal(asked))
}

watch(
  initialized,
  (ready) => {
    if (ready) focusAskedLecture()
  },
  { immediate: true },
)

// A link to another version — from the versions page, a notice — opened even
// when the board was already loaded on another one; a version the board does not
// build (another term's) leaves it where it is.
watch(
  [() => route.query.version, initialized],
  async ([id, ready]) => {
    if (!ready || !id || id === version.value?.id) return
    // Made since the board read the term's versions, perhaps on the versions page.
    const known = () => termVersions.value.some((item) => item.id === id)
    if (!known()) await refreshVersions()
    if (!known()) {
      // Another term's version: the board moves to that term (Phase 6, step 6).
      const asked = await scheduleVersionsService.show(String(id)).catch(() => null)
      if (asked?.semester_id && asked.semester_id !== activeSemester.value?.id) {
        await changeTerm(String(asked.semester_id), { versionId: String(id) })
        return
      }
      followVersionInRoute()
      return
    }
    changeVersion(String(id))
  },
  { immediate: true },
)

/* ---- The studio's layout -------------------------------------------------------------------------- */

const STUDIO_STORE = 'optitime.studio'
const PANEL_TABS = ['lecture', 'conflicts', 'analytics', 'lab']
/**
 * Where each layout ends, by the studio's own width — the application's
 * sidebar takes its share of the window — the narrowest first.
 */
const LAYOUTS = [
  ['phone', 700],
  ['tablet', 1100],
  ['medium', 1440],
]

function readStudio() {
  try {
    return JSON.parse(window.localStorage.getItem(STUDIO_STORE) || '{}') || {}
  } catch {
    return {}
  }
}

const studioSaved = readStudio()
/**
 * How the studio sits on the screen: 'wide' (the explorer, the board and the
 * panel side by side), 'medium' (the explorer folded to a rail), 'tablet' (the
 * panel over the board) or 'phone' (the board alone, the rest in sheets).
 */
const layout = ref('wide')
const explorerRail = ref(Boolean(studioSaved.rail))
/** Below the wide layout: the explorer opened over the board. */
const explorerOut = ref(false)
const panelOpen = ref(studioSaved.panel !== false)
/** On a tablet or a phone: the panel opened over the board. */
const panelOut = ref(false)
const panelTab = ref(PANEL_TABS.includes(studioSaved.tab) ? studioSaved.tab : 'lab')
/** The studio over the whole screen, the application's frame out of the way. */
const focusMode = ref(false)

watch([explorerRail, panelOpen, panelTab], () => {
  try {
    window.localStorage.setItem(
      STUDIO_STORE,
      JSON.stringify({ rail: explorerRail.value, panel: panelOpen.value, tab: panelTab.value }),
    )
  } catch {
    // A private window keeps the layout for this visit only.
  }
})

/** The studio's root, measured: its width chooses the layout. */
const studioEl = ref(null)
let layoutObserver = null

function layoutFor(width) {
  return LAYOUTS.find(([, below]) => width < below)?.[0] ?? 'wide'
}

function readLayout() {
  // Before the studio is drawn, the window less a sidebar is the best guess.
  const guess = window.innerWidth - (window.innerWidth >= 1024 ? 320 : 32)
  const width = studioEl.value?.clientWidth || guess
  const next = layoutFor(width)
  if (next === layout.value) return
  // A few pixels either side of a boundary (a scrollbar coming and going) do
  // not flip the layout back and forth.
  if (layoutFor(width - 16) === layout.value || layoutFor(width + 16) === layout.value) return
  layout.value = next
}

function watchLayout() {
  readLayout()
  if (studioEl.value && typeof ResizeObserver !== 'undefined') {
    layoutObserver = new ResizeObserver(() => readLayout())
    layoutObserver.observe(studioEl.value)
  } else {
    window.addEventListener('resize', readLayout)
  }
}

function unwatchLayout() {
  layoutObserver?.disconnect()
  layoutObserver = null
  window.removeEventListener('resize', readLayout)
}

readLayout()

// A sheet over the board does not outlive a change of layout.
watch(layout, (now) => {
  explorerOut.value = false
  panelOut.value = false
  if (now === 'phone') focusMode.value = false
})

const explorerAsRail = computed(() => {
  if (layout.value === 'wide') return explorerRail.value
  return layout.value !== 'phone' && !explorerOut.value
})
const explorerShown = computed(() => layout.value !== 'phone' || explorerOut.value)
const explorerFloating = computed(() => layout.value !== 'wide' && explorerOut.value)
const panelFloating = computed(() => layout.value === 'tablet' || layout.value === 'phone')
const panelShown = computed(() => (panelFloating.value ? panelOut.value : panelOpen.value))

function setExplorerRail(rail) {
  if (layout.value === 'wide') {
    explorerRail.value = rail
    return
  }
  explorerOut.value = !rail
  if (explorerOut.value) panelOut.value = false
}

/** The panel, on one of its tabs: beside the board, or over it on a small screen. */
function openPanel(tab) {
  if (PANEL_TABS.includes(tab)) panelTab.value = tab
  if (panelFloating.value) {
    explorerOut.value = false
    panelOut.value = true
  } else {
    panelOpen.value = true
  }
}

function closePanel() {
  if (panelFloating.value) panelOut.value = false
  else panelOpen.value = false
}

function closeFloating() {
  explorerOut.value = false
  panelOut.value = false
}

function toggleExplorerSheet() {
  explorerOut.value = !explorerOut.value
  if (explorerOut.value) panelOut.value = false
}

function togglePanelSheet(tab) {
  if (panelOut.value && panelTab.value === tab) panelOut.value = false
  else openPanel(tab)
}

/* ---- What the studio is looking at ------------------------------------------------------------- */

/** The part of the university the week covers, in words: a department, a college, or nothing said. */
const scopeName = computed(() => {
  const named = (list, id) => localName(list.find((item) => item.id === id))
  if (scopeDepartmentId.value) return named(allDepartments.value, scopeDepartmentId.value)
  if (scopeFacultyId.value) return named(faculties.value, scopeFacultyId.value)
  return version.value?.faculty ? localName(version.value.faculty) : ''
})

const departmentIndex = computed(
  () => new Map(allDepartments.value.map((department) => [department.id, department])),
)
const instructorById = computed(
  () => new Map(allInstructors.value.map((instructor) => [`${instructor.id}`, instructor])),
)
const roomById = computed(() => new Map(allRooms.value.map((room) => [`${room.id}`, room])))
const facultyIndex = computed(
  () => new Map((faculties.value ?? []).map((faculty) => [faculty.id, faculty])),
)

/** The Lab's departments under their college, as every department list shows them. */
const { groupChoices } = useOptionGroups()
const labDepartmentGroups = computed(() =>
  groupChoices(departments.value, {
    value: (department) => department.id,
    label: (department) => localName(department),
    heading: (department) => localName(facultyIndex.value.get(department.faculty_id)),
  }),
)

/** The minutes the week is open for teaching, breaks and closed stretches left out. */
const openWeekMinutes = computed(() =>
  [...openMinutesByDay(timeSlots.value, dayWindows.value, days.value).values()].reduce(
    (sum, minutes) => sum + minutes,
    0,
  ),
)

/* ---- The explorer: the week's cohorts, teachers and rooms ------------------------------------------ */

const LEVELS = 'pages.timetableStudio.explorer.levels'

/** A cohort's name: its department, and its year when its courses say one. */
function cohortLabel(departmentId, level) {
  const department = localName(departmentIndex.value.get(departmentId)) || '—'
  if (!level) return department
  const year = te(`${LEVELS}.${level}`)
    ? t(`${LEVELS}.${level}`)
    : t('pages.timetableStudio.explorer.levelN', { level })
  return `${department} · ${year}`
}

const explorerGroups = computed(() => {
  const groups = { cohorts: new Map(), teachers: new Map(), rooms: new Map() }
  const add = (group, value, seed, session) => {
    const entry = groups[group].get(value) ?? { ...seed, value, count: 0, conflicts: 0, minutes: 0 }
    entry.count += 1
    entry.minutes += weeklyMinutes(session)
    if (conflictSet.value.has(session.id)) entry.conflicts += 1
    groups[group].set(value, entry)
  }
  for (const session of shownSessions.value) {
    const cohort = cohortKeyOf(session)
    if (cohort) {
      const course = courseIndex.value.get(session.course_id)
      add(
        'cohorts',
        cohort,
        { department: course.department_id, level: Number(course.level) || 0 },
        session,
      )
    }
    if (session.instructor_id) {
      add(
        'teachers',
        `t:${session.instructor_id}`,
        { id: `${session.instructor_id}`, label: session.instructor_name || '—' },
        session,
      )
    }
    if (session.room_id) {
      add(
        'rooms',
        `r:${session.room_id}`,
        { id: `${session.room_id}`, label: session.room_name || '—' },
        session,
      )
    }
  }

  const lectures = (count) =>
    t(countKey('pages.timetableStudio.lectures', count, { zero: true }), { count })
  const hours = (minutes) => t('pages.timetableStudio.explorer.hours', { count: hoursOf(minutes) })
  const collator = collatorFor(locale.value)

  const cohorts = [...groups.cohorts.values()]
    .map((entry) => ({
      ...entry,
      label: cohortLabel(entry.department, entry.level),
      // The heading it falls under in the board's list: its college.
      section: localName(
        facultyIndex.value.get(departmentIndex.value.get(entry.department)?.faculty_id),
      ),
      sub: `${lectures(entry.count)} · ${hours(entry.minutes)}`,
      hue: courseHue(`${entry.department}`),
      order: localName(departmentIndex.value.get(entry.department)),
    }))
    .sort((a, b) => collator.compare(a.order, b.order) || a.level - b.level)

  const teachers = [...groups.teachers.values()].map((entry) => {
    const teacher = instructorById.value.get(entry.id)
    const max = Number(teacher?.max_work_hours_per_week) || 0
    return {
      ...entry,
      // Under their department in the board's list.
      section: localName(departmentIndex.value.get(teacher?.department_id)),
      sub: max
        ? t('pages.timetableStudio.explorer.hoursOf', { count: hoursOf(entry.minutes), max })
        : `${lectures(entry.count)} · ${hours(entry.minutes)}`,
      meter: max ? entry.minutes / (max * 60) : undefined,
      over: max > 0 && entry.minutes > max * 60,
    }
  })

  const rooms = [...groups.rooms.values()].map((entry) => {
    const room = roomById.value.get(entry.id)
    const seats = Number(room?.capacity) || 0
    const share = openWeekMinutes.value ? Math.min(1, entry.minutes / openWeekMinutes.value) : 0
    const used = t('pages.timetableStudio.explorer.used', { percent: Math.round(share * 100) })
    return {
      ...entry,
      label: (room && localName(room)) || entry.label,
      // Under its building in the board's list.
      section: localName(room?.building) || room?.building_name || '',
      sub: seats
        ? `${t(countKey('pages.coordinatorWeeklySchedule.grid.seats', seats, { hundred: true }), { count: seats })} · ${used}`
        : used,
      meter: share,
    }
  })

  return { cohorts, teachers, rooms }
})

const FOCUS_GROUP = { c: 'cohorts', t: 'teachers', r: 'rooms' }

const focusItem = computed(() => {
  const group = FOCUS_GROUP[focus.value.slice(0, 1)]
  if (!group) return null
  return explorerGroups.value[group].find((item) => item.value === focus.value) ?? null
})
const focusLabel = computed(() => focusItem.value?.label ?? '')

/** Narrows the board to one cohort, teacher or room ('' for the whole week). */
function setFocus(value) {
  focus.value = value || ''
  hoverValue.value = ''
  if (layout.value !== 'wide') explorerOut.value = false
  // The lecture picked stays picked while it is still on the board.
  if (selectedId.value && !boardSessions.value.some((session) => session.id === selectedId.value)) {
    selectedId.value = ''
  }
}

// A focus that no longer holds anything (another version, another scope) lets go.
watch(focusItem, (item) => {
  if (focus.value && !item && initialized.value) focus.value = ''
})

/* ---- Whose timetable: remembered, and narrowed by itself on a large week ------------------------ */

/**
 * A week of a whole institution — three thousand lectures — cannot be read at
 * once: a single day of it drew six hundred lectures on top of each other. So
 * a large week opens on its first year of a department, the board's scope is
 * remembered in this browser (the whole week included, once chosen), and a
 * remembered one that is no longer in the week is let go.
 */
const FOCUS_STORE = 'optitime.board.focus'
/** More lectures than this, and the board opens on one year of a department. */
const BIG_WEEK = 150
const focusSettled = ref(false)

function readSavedFocus() {
  try {
    const raw = window.localStorage.getItem(FOCUS_STORE)
    return raw === null ? null : `${JSON.parse(raw) ?? ''}`
  } catch {
    return null
  }
}

function focusKnown(value) {
  const group = FOCUS_GROUP[`${value}`.slice(0, 1)]
  return Boolean(group) && explorerGroups.value[group].some((item) => item.value === value)
}

watch(
  () => [initialized.value, shownSessions.value.length],
  ([ready, count]) => {
    if (focusSettled.value || !ready || !count) return
    focusSettled.value = true
    if (focus.value) return
    const saved = readSavedFocus()
    if (saved === '') return
    if (saved && focusKnown(saved)) {
      focus.value = saved
      return
    }
    if (count > BIG_WEEK) focus.value = explorerGroups.value.cohorts[0]?.value || ''
  },
  { immediate: true },
)

watch(focus, (value) => {
  if (!focusSettled.value) return
  try {
    window.localStorage.setItem(FOCUS_STORE, JSON.stringify(value || ''))
  } catch {
    // A private window keeps the choice for this visit only.
  }
})

/* ---- Smart placement ------------------------------------------------------------------------------ */

/** The suggestion pointed at, in the panel or on the board: its rank, 0 for none. */
const hotPlace = ref(0)

/** The college a lecture's course belongs to ('' when it is not known). */
function facultyOfSession(session) {
  const course = courseIndex.value.get(session?.course_id)
  return `${departmentIndex.value.get(course?.department_id)?.faculty_id || ''}`
}

/**
 * Whether a room may take a lecture: one of its own college's, or one every
 * college shares — the rule the generator keeps, so a lecture moved by hand
 * is not offered another college's building either.
 */
function roomOpenTo(room, session) {
  const faculty = facultyOfSession(session)
  return !faculty || !room?.faculty_id || `${room.faculty_id}` === faculty
}

function placesFor(session, limit) {
  return rankPlaces(
    session,
    {
      sessions: allSessions.value,
      days: days.value,
      slots: timeSlots.value,
      dayWindows: dayWindows.value,
      availability: boardAvailability.value,
      rooms: allRooms.value.filter((room) => roomOpenTo(room, session)),
      section: sectionOf(session),
      nameOf: localName,
    },
    limit,
  )
}

/** The best places for the lecture picked, ranked, and how many clean places it has at all. */
const smart = computed(() => {
  const session = selectedSession.value
  if (!session || !movable.value || session.is_locked) return { places: [], open: 0 }
  const { places, open } = placesFor(session, 5)
  return {
    places: places.map((place, index) => ({
      ...place,
      rank: index + 1,
      // Said where the place is drawn: when, where, and why it is a good one.
      title: [
        `${dayName(place.day, locale.value)} ${place.start}–${place.end}`,
        place.roomName,
        ...place.reasons.map((reason) => t(`pages.timetableStudio.smart.reasons.${reason}`)),
      ].join(' · '),
    })),
    open,
  }
})

/** A suggested place taken: the lecture moves there, checked and undone like any move. */
function moveToPlace(place) {
  const session = selectedSession.value
  if (!session || !place) return
  hotPlace.value = 0
  if (applyMove({ id: session.id, day: place.day, start: place.start, roomId: place.roomId })) {
    sayMoved(session, place)
  }
}

/** A lecture moved to a place the studio found for it, said in words. */
function sayMoved(session, place) {
  toast.success(
    t('pages.timetableStudio.moved', {
      course: session.course_code || session.course_name || '—',
      day: dayName(place.day, locale.value),
      start: place.start,
      room: place.roomName,
    }),
  )
}

// Another lecture, other suggestions; let go of one, and its sheet closes on a small screen.
watch(selectedId, (id) => {
  hotPlace.value = 0
  if (!id && panelFloating.value && panelTab.value === 'lecture') panelOut.value = false
})

/* ---- The conflict center ------------------------------------------------------------------------- */

/** Every problem of the week shown, by kind; a clash with a lecture outside it counts too. */
const studioConflicts = computed(() => {
  const shown = new Set(shownSessions.value.map((session) => session.id))
  return conflictGroups(allSessions.value, {
    roomOf,
    sectionOf,
    labIds: labIds.value,
    isLab: isLabRoom,
    availability: boardAvailability.value,
    serverRules: serverRules.value,
  })
    .map((group) => ({
      ...group,
      items: group.items.filter((item) => item.ids.some((id) => shown.has(id))),
    }))
    .filter((group) => group.items.length)
})

const conflictTotal = computed(() => conflictCount(studioConflicts.value))
const fixingKey = ref('')

function sessionById(id) {
  return allSessions.value.find((session) => session.id === id) ?? null
}

/** Whether moving a problem's lecture can mend it: one that is not locked. */
function canFixConflict(item) {
  const session = sessionById(item.primary)
  return Boolean(session) && !session.is_locked
}

/* ---- Typed conflicts, their mends and the quality (Phase 6, step 8) ------------------------- */

/** The board's own kinds, as the server's types, for the list that stands in for the server's. */
const BOARD_TYPES = {
  room: 'room_double_booked',
  teacher: 'instructor_double_booked',
  section: 'section_double_booked',
  closed: 'instructor_unavailable',
  elsewhere: 'room_taken_elsewhere',
  seats: 'room_capacity_exceeded',
  lab: 'room_type_mismatch',
  rules: 'rule_breached',
}

const sessionIndex = computed(
  () => new Map(allSessions.value.map((session) => [`${session.id}`, session])),
)

/** What the conflicts and the quality name, read from what the board holds. */
const conflictNames = computed(() => ({
  t,
  locale: locale.value,
  lecture: (id) => {
    const session = sessionIndex.value.get(`${id}`)
    return session
      ? [session.course_code, session.section_name].filter(Boolean).join(' · ') || '—'
      : '—'
  },
  room: (id) => {
    const room = roomById.value.get(`${id}`)
    return (room && localName(room)) || '—'
  },
  teacher: (id) => instructorById.value.get(`${id}`)?.name || '—',
  rule: (key) =>
    te(`pages.constraintsManagement.scoped.rules.${key}`)
      ? t(`pages.constraintsManagement.scoped.rules.${key}`)
      : key,
  capacity: (id) => Number(roomById.value.get(`${id}`)?.capacity) || 0,
}))

/** Whether the server has spoken about the week the board shows. */
const serverSpoke = computed(
  () =>
    !(reviewing.value && showing.value === 'generated') &&
    ['ready', 'checking'].includes(serverCheck.value.state) &&
    Boolean(serverCheck.value.source),
)

/** The quality out of 100 from the eight soft rules, as the server measured the week. */
const serverQuality = computed(() => (serverSpoke.value ? serverCheck.value.quality : null))

/**
 * Every conflict of the week shown, typed: the server's, with their mends
 * and decisions, or the board's own while the server has not spoken.
 */
const conflictItems = computed(() => {
  const shown = new Set(shownSessions.value.map((session) => `${session.id}`))
  if (serverSpoke.value) {
    return serverCheck.value.conflicts
      .map((conflict) => {
        const lectures = (conflict.lectures ?? [])
          .map((id) => sessionIndex.value.get(`${id}`))
          .filter(Boolean)
        const movable = lectures.find((session) => !session.is_locked)
        return {
          ...conflict,
          lectures,
          primary: `${(movable ?? lectures[0])?.id ?? ''}`,
          // Put into words once it is on screen: there may be thousands.
          get sentence() {
            return conflictSentence(conflict, conflictNames.value)
          },
          source: 'server',
        }
      })
      .filter((item) => !item.lectures.length || item.lectures.some((s) => shown.has(`${s.id}`)))
  }
  return studioConflicts.value.flatMap((group) =>
    group.items.map((item) => ({
      key: item.key,
      type: BOARD_TYPES[item.kind] ?? 'rule_breached',
      severity: 'hard',
      status: 'open',
      lectures: item.sessions,
      primary: item.primary,
      details: {},
      movable: true,
      sentence: boardSentence(item),
      source: 'board',
    })),
  )
})

/**
 * The hard conflicts still open: the server's once it has checked the week,
 * the board's own until then. The KPI and the panel's tab show the same.
 */
const openHardCount = computed(() =>
  serverSpoke.value
    ? conflictItems.value.filter((item) => item.severity === 'hard' && item.status !== 'ignored')
        .length
    : conflictTotal.value,
)

/** The board's own problem in a sentence (while the server has not spoken). */
function boardSentence(item) {
  const base = 'pages.timetableStudio.conflicts.say'
  switch (item.kind) {
    case 'room':
      return t(`${base}.room`, { room: item.room || '—' })
    case 'teacher':
      return t(`${base}.teacher`, { teacher: item.teacher || '—' })
    case 'section':
      return t(`${base}.section`, { section: item.section || '—' })
    case 'closed':
      return t(`${base}.closed`, { teacher: item.teacher || '—' })
    case 'elsewhere':
      return item.what === 'teacher'
        ? t(`${base}.elsewhereTeacher`, { teacher: item.teacher || '—' })
        : t(`${base}.elsewhereRoom`, { room: item.room || '—' })
    case 'seats':
      return t(`${base}.seats`, {
        seats: item.seats,
        capacity: item.capacity,
        room: item.room || '—',
      })
    case 'lab':
      return t(`${base}.lab`, { room: item.room || '—' })
    default:
      return (item.codes ?? []).map((code) => ruleText(code)).join(' · ')
  }
}

/** Whether a soft conflict may be set aside here: a version the board changes. */
const canDecideConflicts = computed(
  () =>
    editable.value &&
    serverCheck.value.source === 'live' &&
    authStore.hasPermission('schedules.update'),
)

function describeFix(fix) {
  return suggestionText(fix, conflictNames.value)
}

async function setConflictAside(item, reason) {
  try {
    await ignoreConflict(item, reason)
    toast.success(t('pages.timetableStudio.conflicts.aside.saved'))
  } catch (error) {
    toast.error(describeApiError(error))
    throw error
  }
}

async function bringConflictBack(item) {
  try {
    await restoreConflict(item)
    toast.success(t('pages.timetableStudio.conflicts.aside.restored'))
  } catch (error) {
    toast.error(describeApiError(error))
    throw error
  }
}

/**
 * A mend chosen: its moves made on the board in one step, which Ctrl+Z
 * undoes whole. Nothing is saved until the week is.
 */
function applySuggestion(fix) {
  if (!editable.value || !movable.value || reviewing.value) return
  const steps = []
  for (const move of fix?.moves ?? []) {
    const session = editableDraft.value?.sessions?.find(
      (item) => `${item.id}` === `${move.lecture}`,
    )
    if (!session || session.is_locked) {
      toast.info(t('pages.coordinatorWeeklySchedule.inspector.lockedNoMove'))
      return
    }
    steps.push({
      id: session.id,
      from: { day: session.day, start: session.start, room_id: session.room_id },
      to: { day: move.day, start: move.start, room_id: move.room_id },
    })
  }
  const done = []
  for (const step of steps) {
    if (!moveSession(step.id, step.to.day, step.to.start, step.to.room_id)) {
      for (const back of done.reverse())
        moveSession(back.id, back.from.day, back.from.start, back.from.room_id)
      toast.warning(t('pages.coordinatorWeeklySchedule.toasts.moveNoRoom'))
      return
    }
    done.push(step)
  }
  if (!steps.length) return
  history.record(steps.length === 1 ? steps[0] : { moves: steps })
  toast.success(
    t('pages.timetableStudio.conflicts.fixes.applied', { what: describeFix(fix).title }),
  )
  nextTick(() => tableRef.value?.reveal(steps[0].id))
}

/** Mends one problem: the lecture to move goes to its best clean place. */
function fixConflict(item) {
  if (!editable.value || fixingKey.value) return
  const session = sessionById(item.primary)
  if (!session || session.is_locked) return
  fixingKey.value = item.key
  try {
    const [best] = placesFor(session, 1).places
    const course = session.course_code || session.course_name || '—'
    if (!best) {
      toast.warning(t('pages.timetableStudio.conflicts.noPlace', { course }))
      return
    }
    if (applyMove({ id: session.id, day: best.day, start: best.start, roomId: best.roomId })) {
      sayMoved(session, best)
    }
  } finally {
    fixingKey.value = ''
  }
}

/** A lecture named elsewhere (the conflict center, the palette): picked and brought into view. */
function revealLecture(id) {
  if (!id) return
  if (!shownSessions.value.some((session) => session.id === id)) clearView()
  if (!boardSessions.value.some((session) => session.id === id)) focus.value = ''
  if (highlightIds.value && !highlightIds.value.has(id)) clearLens()
  selectedId.value = id
  nextTick(() => tableRef.value?.reveal(id))
}

/* ---- The week's figures --------------------------------------------------------------------------- */

const studioHeat = computed(() =>
  heatGrid(shownSessions.value, days.value, axisOf(timeSlots.value, shownSessions.value)),
)
const studioDays = computed(() => dayLoads(shownSessions.value, days.value))
const studioTeachers = computed(() => weekLoads(shownSessions.value, instructorById.value))

/** The rooms a week could use: those it uses, and the ones of its college. */
function roomsAround(sessions) {
  const used = new Set(sessions.map((session) => `${session.room_id}`))
  const faculty = `${scopeFacultyId.value || version.value?.faculty?.id || ''}`
  return allRooms.value.filter(
    (room) =>
      used.has(`${room.id}`) || (faculty && `${room.faculty_id}` === faculty && isUsableRoom(room)),
  )
}

const studioRooms = computed(() =>
  roomUsage(
    shownSessions.value,
    roomsAround(shownSessions.value),
    openWeekMinutes.value,
    localName,
  ),
)

/** The sections still to place, of the college or the department read. */
const shownUnplaced = computed(() =>
  unplaced.value.filter((row) => inViewCourse(`${row.course_id ?? ''}`)),
)

/** Meetings the term asks for that are not on the week shown. */
const missingMeetings = computed(() => {
  if (reviewing.value && showing.value === 'generated') {
    const left = generatedDraft.value?.meta?.unplaced
    return Array.isArray(left)
      ? left.filter((row) => inViewCourse(`${row?.course_id ?? ''}`)).length
      : 0
  }
  return shownUnplaced.value.reduce((sum, row) => sum + (row.missing?.length ?? 0), 0)
})

const studioScore = computed(() =>
  qualityScore({
    sessions: shownSessions.value,
    missing: missingMeetings.value,
    conflictIds: conflictSet.value,
    resolve: (session) => ({ room: roomOf(session), section: sectionOf(session) }),
    days: days.value,
  }),
)

/* ---- The figures across the top ------------------------------------------------------------------- */

const KPI = 'pages.timetableStudio.kpis'

/** The server's own check of the unsaved week, as a figure (Phase 6, step 6). */
function checkFigure() {
  const base = { key: 'check', icon: 'bi bi-shield-check', label: t(`${KPI}.check`) }
  if (reviewing.value) {
    const soft = Number(generatedDraft.value?.meta?.soft_penalty)
    return {
      ...base,
      icon: 'bi bi-sliders',
      value: Number.isFinite(soft) ? formatNumber(soft, 1) : '—',
      note: t(`${KPI}.softProposal`),
    }
  }
  const check = serverCheck.value
  if (check.state === 'checking') {
    return { ...base, icon: 'bi bi-arrow-repeat', value: '…', note: t(`${KPI}.checking`) }
  }
  if (check.state === 'ready' && check.hardCount) {
    return {
      ...base,
      icon: 'bi bi-shield-exclamation',
      value: formatNumber(check.hardCount),
      tone: 'critical',
      note: t(`${KPI}.serverProblems`),
    }
  }
  if (check.state === 'ready') {
    const delta = Number(check.softDelta) || 0
    return {
      ...base,
      value: t(`${KPI}.clean`),
      tone: 'good',
      note: delta
        ? t(delta < 0 ? `${KPI}.better` : `${KPI}.worse`, {
            amount: formatNumber(Math.abs(delta), 1),
          })
        : t(`${KPI}.softNow`, { amount: formatNumber(Number(check.softPenalty) || 0, 1) }),
      noteIcon: delta < 0 ? 'bi bi-graph-up-arrow' : delta > 0 ? 'bi bi-graph-down-arrow' : '',
    }
  }
  return {
    ...base,
    icon: 'bi bi-shield',
    value: '—',
    note: t(check.state === 'failed' ? `${KPI}.checkFailed` : `${KPI}.checkIdle`),
  }
}

const kpis = computed(() => {
  // The server's quality from the eight soft rules once it has measured the
  // week (Phase 6, step 8); the board's own estimate until then.
  const measured = serverQuality.value?.score
  const score =
    measured !== null && measured !== undefined
      ? { score: Math.round(measured) }
      : studioScore.value
  const placed = shownSessions.value.length
  const missing = missingMeetings.value
  const required = placed + missing
  const tone = !placed
    ? 'neutral'
    : measured !== null && measured !== undefined
      ? qualityTone(measured)
      : scoreTone(score.score)
  const used = studioRooms.value.filter((room) => room.minutes > 0)
  const roomShare = used.length ? used.reduce((sum, room) => sum + room.share, 0) / used.length : 0
  const teachers = studioTeachers.value
  const over = teachers.filter((teacher) => teacher.over).length
  const clashes = openHardCount.value
  return [
    {
      key: 'quality',
      icon: 'bi bi-stars',
      label: t(`${KPI}.quality`),
      value: placed ? score.score : '—',
      tone,
      note: placed ? t(`${KPI}.tone.${tone}`) : t(`${KPI}.noWeek`),
      hint: t(`${KPI}.qualityHint`),
    },
    {
      key: 'placed',
      icon: 'bi bi-grid-3x3-gap-fill',
      label: t(`${KPI}.placed`),
      value: formatNumber(placed),
      suffix: missing ? ` / ${formatNumber(required)}` : '',
      meter: required ? placed / required : 0,
      tone: missing ? 'warning' : placed ? 'good' : 'neutral',
      note: missing
        ? t(countKey(`${KPI}.missing`, missing, { hundred: true }), { count: missing })
        : placed
          ? t(`${KPI}.allPlaced`)
          : '',
      noteIcon: missing ? 'bi bi-inboxes' : placed ? 'bi bi-check2-all' : '',
    },
    {
      key: 'conflicts',
      icon: 'bi bi-exclamation-triangle',
      label: t(`${KPI}.conflicts`),
      value: formatNumber(clashes),
      tone: clashes ? 'critical' : placed ? 'good' : 'neutral',
      note: clashes
        ? t(countKey(`${KPI}.involved`, stats.value.conflicted), {
            count: stats.value.conflicted,
          })
        : placed
          ? t(`${KPI}.noConflicts`)
          : '',
      noteIcon: clashes ? 'bi bi-crosshair' : placed ? 'bi bi-shield-check' : '',
    },
    {
      key: 'rooms',
      icon: 'bi bi-door-open',
      label: t(`${KPI}.rooms`),
      value: formatNumber(Math.round(roomShare * 100)),
      suffix: '%',
      meter: roomShare,
      note: t(countKey(`${KPI}.roomsUsed`, used.length, { zero: true }), { count: used.length }),
      hint: t(`${KPI}.roomsHint`),
    },
    {
      key: 'teachers',
      icon: 'bi bi-person-video3',
      label: t(`${KPI}.teachers`),
      value: formatNumber(teachers.length),
      tone: over ? 'warning' : 'neutral',
      note: over
        ? t(countKey(`${KPI}.over`, over), { count: over })
        : teachers.length
          ? t(`${KPI}.withinContracts`)
          : '',
      noteIcon: over ? 'bi bi-exclamation-octagon' : '',
    },
    checkFigure(),
  ]
})

/** A figure clicked opens what explains it. */
function openKpi(key) {
  if (key === 'conflicts' || key === 'check') {
    openPanel(reviewing.value && key === 'check' ? 'lab' : 'conflicts')
    return
  }
  const canPlace = canUpdate.value && versionEditable.value && !reviewing.value
  if (key === 'placed' && missingMeetings.value && canPlace) {
    unplacedOpen.value = true
    nextTick(() =>
      unplacedEl.value?.scrollIntoView({
        block: 'nearest',
        behavior: uiStore.isMotionReduced ? 'auto' : 'smooth',
      }),
    )
    return
  }
  openPanel(reviewing.value && key === 'placed' ? 'lab' : 'analytics')
}

/* ---- The panel -------------------------------------------------------------------------------------- */

const panelTabs = computed(() => {
  const base = 'pages.timetableStudio.panel.tabs'
  const running = generating.value && generation.value.active
  return [
    { key: 'lecture', icon: 'bi bi-info-square', label: t(`${base}.lecture`) },
    {
      key: 'conflicts',
      icon: 'bi bi-shield-exclamation',
      label: t(`${base}.conflicts`),
      badge: openHardCount.value ? formatNumber(openHardCount.value) : '',
      tone: openHardCount.value ? 'critical' : '',
    },
    { key: 'analytics', icon: 'bi bi-bar-chart-line', label: t(`${base}.analytics`) },
    {
      key: 'lab',
      icon: 'bi bi-cpu',
      label: t(`${base}.lab`),
      badge: running
        ? `${Math.round(Number(generation.value.progress) || 0)}%`
        : reviewing.value
          ? t(`${base}.new`)
          : '',
      tone: reviewing.value ? 'good' : '',
    },
  ]
})

// A generated week to review brings the lab and its account of the week.
watch(reviewing, (now) => {
  if (now && layout.value !== 'phone') openPanel('lab')
})

/** The proposal on the board, in a line: how much it placed, by what, how much it changes. */
const reviewSummary = computed(() => {
  const draft = generatedDraft.value
  if (!draft) return ''
  const placed = draft.sessions?.length ?? 0
  const left = Array.isArray(draft.meta?.unplaced) ? draft.meta.unplaced.length : 0
  const changes = changedPlacements(draft.sessions, editableDraft.value?.sessions).size
  return [
    t('pages.timetableStudio.lab.placed', { placed, total: placed + left }),
    usedAlgorithm.value && t(`pages.timetableStudio.lab.algorithms.${usedAlgorithm.value}`),
    t(countKey('pages.timetableStudio.review.changes', changes, { zero: true }), {
      count: changes,
    }),
  ]
    .filter(Boolean)
    .join(' · ')
})

/* ---- The command palette ------------------------------------------------------------------------ */

const paletteOpen = ref(false)
const LENS_ICON = {
  days: 'bi bi-layout-three-columns',
  rooms: 'bi bi-door-open',
  teachers: 'bi bi-person-video3',
  week: 'bi bi-calendar3',
}
const GROUP_ICON = {
  cohorts: 'bi bi-mortarboard',
  teachers: 'bi bi-person',
  rooms: 'bi bi-door-closed',
}

const paletteItems = computed(() => {
  const P = 'pages.timetableStudio.palette.actions'
  const items = []
  const action = (key, icon, label, hint = '') =>
    items.push({ key: `a:${key}`, group: 'actions', icon, label, hint })

  if (canRunGeneration.value) {
    action(
      'generate',
      'bi bi-magic',
      t(`${P}.generate`),
      t(`pages.timetableStudio.lab.algorithms.${selectedAlgorithm.value}`),
    )
  }
  if (editable.value && conflictTotal.value) {
    action('fixAll', 'bi bi-bandaid', t(`${P}.fixAll`), formatNumber(conflictTotal.value))
  }
  if (editable.value && hasUnsavedChanges.value) {
    action('save', 'bi bi-cloud-arrow-up', t(`${P}.save`), 'Ctrl+S')
  }
  if (shownSessions.value.length) {
    action('pdf', 'bi bi-filetype-pdf', t(`${P}.pdf`))
    action('print', 'bi bi-printer', t(`${P}.print`))
    action('xlsx', 'bi bi-file-earmark-spreadsheet', t(`${P}.xlsx`))
    action('ics', 'bi bi-calendar2-week', t(`${P}.ics`))
  }
  action('conflicts', 'bi bi-shield-exclamation', t(`${P}.conflicts`))
  action('analytics', 'bi bi-bar-chart-line', t(`${P}.analytics`))
  action('lab', 'bi bi-cpu', t(`${P}.lab`))
  for (const [lens, icon] of Object.entries(LENS_ICON)) {
    action(
      `lens:${lens}`,
      icon,
      t(`${P}.lens`, { name: t(`pages.coordinatorWeeklySchedule.grid.lenses.${lens}`) }),
    )
  }
  if (layout.value !== 'phone') {
    action(
      'focusMode',
      focusMode.value ? 'bi bi-fullscreen-exit' : 'bi bi-arrows-fullscreen',
      focusMode.value
        ? t('pages.timetableStudio.focusModeOff')
        : t('pages.timetableStudio.focusModeOn'),
    )
  }
  if (editable.value) {
    action('byHand', 'bi bi-pencil-square', t('pages.coordinatorWeeklySchedule.addLecture.byHand'))
  }
  if (focus.value) action('clearFocus', 'bi bi-x-circle', t('pages.timetableStudio.clearFocus'))

  for (const [group, list] of Object.entries(explorerGroups.value)) {
    for (const item of list) {
      items.push({
        key: `f:${item.value}`,
        group,
        icon: GROUP_ICON[group],
        label: item.label,
        hint: item.sub,
      })
    }
  }
  for (const session of shownSessions.value) {
    items.push({
      key: `l:${session.id}`,
      group: 'lectures',
      icon: 'bi bi-journal-text',
      label: [session.course_code, session.course_name].filter(Boolean).join(' '),
      hint: `${dayName(session.day, locale.value)} ${session.start}`,
      keywords: [session.section_name, session.instructor_name, session.room_name]
        .filter(Boolean)
        .join(' '),
    })
  }
  return items
})

/** What the palette was asked for. */
function runPaletteItem(item) {
  const [kind, ...rest] = `${item?.key || ''}`.split(':')
  const value = rest.join(':')
  if (kind === 'f') {
    setFocus(value)
    return
  }
  if (kind === 'l') {
    revealLecture(value)
    openPanel('lecture')
    return
  }
  if (value.startsWith('lens:')) {
    tableRef.value?.showLens(value.slice(5))
    return
  }
  switch (value) {
    case 'generate':
      runGenerate()
      break
    case 'fixAll':
      fixIssues()
      break
    case 'save':
      save()
      break
    case 'pdf':
    case 'print':
    case 'xlsx':
    case 'ics':
      runExport({ format: value, scope: focus.value ? 'focus' : 'all' })
      break
    case 'conflicts':
    case 'analytics':
    case 'lab':
      openPanel(value)
      break
    case 'focusMode':
      focusMode.value = !focusMode.value
      break
    case 'byHand':
      buildingByHand.value = !buildingByHand.value
      break
    case 'clearFocus':
      setFocus('')
      break
  }
}

/* ---- Taking the week out: a PDF, the printer, Excel, a calendar -------------------------------------- */

const exportLists = computed(() =>
  Object.fromEntries(
    Object.entries(explorerGroups.value).map(([group, list]) => [
      group,
      list.map((item) => ({ value: item.value, label: item.label, section: item.section })),
    ]),
  ),
)

const termTitle = computed(() => localName(activeSemester.value))

const {
  open: exportOpen,
  busy: exportBusy,
  printSheets,
  run: runExport,
} = useTimetableExport({
  sessions: shownSessions,
  days,
  slots: timeSlots,
  term: activeSemester,
  title: computed(
    () => viewName.value || scopeName.value || t('pages.timetableStudio.print.wholeWeek'),
  ),
  subtitle: computed(() =>
    [termTitle.value, scopeName.value, viewName.value].filter(Boolean).join(' · '),
  ),
  lists: exportLists,
  matches: matchesFocus,
  focus,
  // The workbook's loads and rooms: the teachers of the lectures taken out, and the rooms they use.
  extras: (sessions) => ({
    teachers: weekLoads(sessions, instructorById.value),
    rooms: roomUsage(sessions, roomsAround(sessions), openWeekMinutes.value, localName).filter(
      (room) => room.minutes > 0,
    ),
  }),
})

// The first visit opens the panel on what matters most: the lab before there is a
// week, its problems while it has some, its figures once it is clean.
if (!PANEL_TABS.includes(studioSaved.tab)) {
  const stop = watch(initialized, (ready) => {
    if (!ready) return
    panelTab.value = !shownSessions.value.length
      ? 'lab'
      : conflictTotal.value
        ? 'conflicts'
        : 'analytics'
    stop()
  })
}

/* ---- Keyboard ------------------------------------------------------------------------------------------ */

function onKeydown(event) {
  const tag = `${event.target?.tagName || ''}`.toLowerCase()
  const typing = ['input', 'select', 'textarea'].includes(tag) || event.target?.isContentEditable
  const mod = event.ctrlKey || event.metaKey
  const key = `${event.key || ''}`.toLowerCase()

  if (mod && key === 's') {
    event.preventDefault()
    save()
  } else if (mod && key === 'z' && !typing) {
    event.preventDefault()
    if (event.shiftKey) redo()
    else undo()
  } else if (mod && key === 'y' && !typing) {
    event.preventDefault()
    redo()
  } else if (key === 'escape' && !paletteOpen.value && !exportOpen.value) {
    // One step back at a time: the lecture, the filters, the focus, the full screen.
    if (selectedId.value) selectedId.value = ''
    else if (highlightIds.value) clearLens()
    else if (focus.value) setFocus('')
    else if (focusMode.value) focusMode.value = false
  } else if (key === '/' && !typing) {
    event.preventDefault()
    searchEl.value?.focus()
  }
}

/** Ctrl+K opens the palette, before the top bar's own search takes the keystroke. */
function onPaletteKey(event) {
  if (!(event.ctrlKey || event.metaKey) || `${event.key || ''}`.toLowerCase() !== 'k') return
  event.preventDefault()
  event.stopImmediatePropagation()
  paletteOpen.value = !paletteOpen.value
}

/* ---- Leaving with unsaved changes ------------------------------------------------------------------------ */

function onBeforeUnload(event) {
  if (!hasUnsavedChanges.value) return
  event.preventDefault()
  event.returnValue = ''
}

onBeforeRouteLeave(() => {
  if (hasUnsavedChanges.value && !window.confirm(t('pages.coordinatorWeeklySchedule.unsavedLeave')))
    return false
  return true
})

// A lecture that disappears (for example when switching versions) closes the inspector.
watch(selectedSession, (session) => {
  if (!session) selectedId.value = ''
})

onMounted(() => {
  window.addEventListener('keydown', onKeydown)
  window.addEventListener('keydown', onPaletteKey, true)
  window.addEventListener('beforeunload', onBeforeUnload)
  watchLayout()
})

onBeforeUnmount(() => {
  window.removeEventListener('keydown', onKeydown)
  window.removeEventListener('keydown', onPaletteKey, true)
  window.removeEventListener('beforeunload', onBeforeUnload)
  unwatchLayout()
})
</script>

<style scoped>
/* ====================== The studio ====================== */

.st {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 14px;
  min-width: 0;
}

/* Full screen: the studio over the application's frame, for working the week. */
.st.is-focus {
  position: fixed;
  inset: 0;
  z-index: 70;
  align-content: start;
  padding: 14px clamp(12px, 1.6vw, 22px) 18px;
  overflow-y: auto;
  overscroll-behavior: contain;
  background: var(--ot-bg);
  animation: ot-fade var(--ot-d-base) var(--ot-ease-out);
}

/* ---- The bar ---------------------------------------------------------------------------- */

.st__head {
  position: relative;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: space-between;
  gap: 12px 16px;
  padding: 12px 14px;
  overflow: hidden;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background:
    radial-gradient(
      120% 150% at 0% 0%,
      color-mix(in srgb, var(--ot-brand-500) 13%, transparent),
      transparent 55%
    ),
    radial-gradient(
      90% 130% at 100% 100%,
      color-mix(in srgb, var(--ot-violet) 11%, transparent),
      transparent 60%
    ),
    var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  animation: ot-settle 520ms var(--ot-ease-out) both;
}

.st__brand {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px 12px;
  min-width: 0;
}

.st__logo {
  display: grid;
  flex: none;
  place-items: center;
  width: 44px;
  height: 44px;
  border-radius: 14px;
  background: linear-gradient(135deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
  font-size: var(--ot-t-lg);
  box-shadow: 0 10px 22px -10px color-mix(in srgb, var(--ot-brand-500) 80%, transparent);
  animation: st-logo 7s var(--ot-ease) infinite;
}

@keyframes st-logo {
  50% {
    transform: rotate(-6deg) scale(1.04);
  }
}

.st__titles {
  display: grid;
  min-width: 0;
}

.st__eyebrow {
  overflow: hidden;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  text-overflow: ellipsis;
  white-space: nowrap;
}

.st__title {
  margin: 0;
  font-size: clamp(1.15rem, 1.5vw, 1.4rem);
  font-weight: 700;
  letter-spacing: var(--ot-track-tight);
  color: var(--ot-text);
}

.st__actions {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
}

.st__cmd {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  min-height: 40px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: color-mix(in srgb, var(--ot-surface) 82%, transparent);
  font: inherit;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-soft);
  cursor: pointer;
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.st__cmd:hover {
  border-color: var(--ot-brand-400);
  color: var(--ot-text);
}

.st__cmd i {
  color: var(--ot-brand-500);
}

kbd {
  padding: 1px 6px;
  border: 1px solid var(--ot-border);
  border-radius: 6px;
  background: var(--ot-surface-2);
  font: inherit;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  white-space: nowrap;
}

.st__icon-btn {
  display: grid;
  place-items: center;
  width: 40px;
  height: 40px;
  border: 1px solid var(--ot-border);
  border-radius: 12px;
  background: var(--ot-surface);
  color: var(--ot-text-soft);
  font-size: var(--ot-t-base);
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.st__icon-btn:hover:not(:disabled) {
  color: var(--ot-text);
  transform: translateY(-1px);
}

.st__icon-btn.is-on {
  border-color: var(--ot-brand-400);
  background: var(--ot-brand-50);
  color: var(--ot-brand-700);
}

.st__icon-btn:disabled {
  opacity: 0.5;
  cursor: not-allowed;
}

.st__cmd:focus-visible,
.st__icon-btn:focus-visible,
.st__toggle:focus-visible,
.st__review-btn:focus-visible,
.st__dock-btn:focus-visible,
.st__match button:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

/* ---- Status chips ---- */

.chip {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 26px;
  padding: 0 11px;
  border-radius: var(--ot-r-pill);
  font-size: var(--ot-t-xs);
  font-weight: 600;
  white-space: nowrap;
}

.chip__dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  background: currentColor;
}

.chip--draft {
  background: color-mix(in srgb, var(--ot-amber) 16%, transparent);
  color: #b45309;
}

.chip--published {
  background: color-mix(in srgb, var(--ot-emerald) 16%, transparent);
  color: #047857;
}

.chip--reviewing {
  background: color-mix(in srgb, var(--ot-violet) 14%, transparent);
  color: #7e22ce;
}

.chip--reviewing .chip__dot {
  animation: ot-blink 1.2s var(--ot-ease) infinite;
}

/* A version's statuses (Phase 6, step 5). */
.chip--submitted {
  background: color-mix(in srgb, var(--ot-amber) 16%, transparent);
  color: #b45309;
}

.chip--submitted .chip__dot {
  animation: ot-blink 1.6s var(--ot-ease) infinite;
}

.chip--returned {
  background: color-mix(in srgb, #e11d48 12%, transparent);
  color: #be123c;
}

.chip--approved {
  background: color-mix(in srgb, #0d9488 14%, transparent);
  color: #0f766e;
}

.chip--archived {
  background: var(--ot-surface-3);
  color: var(--ot-text-faint);
}

.chip--unsaved {
  background: color-mix(in srgb, var(--ot-brand-500) 12%, transparent);
  color: var(--ot-brand-700);
}

.chip--saved {
  background: var(--ot-surface-3);
  color: var(--ot-text-muted);
}

.hist {
  display: inline-flex;
  padding: 3px;
  border: 1px solid var(--ot-border);
  border-radius: 12px;
  background: var(--ot-surface-3);
}

.hist__btn {
  display: grid;
  place-items: center;
  width: 34px;
  height: 34px;
  border: none;
  border-radius: 9px;
  background: transparent;
  color: var(--ot-text);
  font-size: 16px;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-spring);
}

.hist__btn:hover:not(:disabled) {
  background: var(--ot-surface);
  transform: rotate(-12deg);
}

.hist__btn:last-child:hover:not(:disabled) {
  transform: rotate(12deg);
}

.hist__btn:disabled {
  color: var(--ot-text-faint);
  cursor: not-allowed;
}

.hist__btn:focus-visible {
  outline: none;
  box-shadow: var(--ot-ring);
}

.comments-hint {
  margin: 0 0 12px;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-faint);
}

/* ---- Notes worth reading once ---------------------------------------------------------- */

.st__notes {
  display: grid;
  gap: 8px;
}

.st__note {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 10px 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-md);
  background: var(--ot-surface);
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-soft);
}

.st__note > i {
  margin-top: 2px;
  font-size: var(--ot-t-base);
  color: var(--ot-text-muted);
}

.st__note-text {
  flex: 1;
  min-width: 0;
  overflow-wrap: anywhere;
}

.st__note-text strong {
  margin-inline-end: 4px;
  color: var(--ot-text);
}

/* ---- Explorer · board · panel ----------------------------------------------------------- */

.st__body {
  --st-explorer: 248px;
  --st-panel: 360px;

  position: relative;
  display: grid;
  grid-template-columns: var(--st-explorer) minmax(0, 1fr) var(--st-panel);
  align-items: start;
  gap: 14px;
  min-width: 0;
}

.st__body.has-rail {
  --st-explorer: 58px;
}

.st__body:not(.has-panel) {
  grid-template-columns: var(--st-explorer) minmax(0, 1fr);
}

.st__explorer {
  grid-row: 1;
  grid-column: 1;
}

.st__canvas {
  grid-row: 1;
  grid-column: 2;
}

.st__panel {
  grid-row: 1;
  grid-column: 3;
}

/* The explorer and the panel stay in view while the board scrolls past. */
.st__explorer,
.st__panel {
  position: sticky;
  top: 0;
  max-height: calc(100dvh - 112px);
  animation: ot-settle 520ms var(--ot-ease-out) 80ms both;
}

.st.is-focus .st__explorer,
.st.is-focus .st__panel {
  max-height: calc(100dvh - 32px);
}

/* Over the board, below the wide layout: a drawer from its own side. */
.st__explorer.is-floating,
.st__panel.is-floating {
  position: fixed;
  top: 84px;
  bottom: 12px;
  z-index: 66;
  max-height: none;
  box-shadow: var(--ot-shadow-xl);
  animation: st-drawer 260ms var(--ot-ease-out) both;
}

.st__explorer.is-floating {
  inset-inline-start: calc(var(--sb-track, 0px) + 12px);
  width: min(320px, calc(100vw - 24px));
}

.st__panel.is-floating {
  inset-inline-end: 12px;
  width: min(410px, calc(100vw - 24px));
}

.st.is-focus .st__explorer.is-floating,
.st.is-focus .st__panel.is-floating {
  top: 12px;
}

.st.is-focus .st__explorer.is-floating {
  inset-inline-start: 12px;
}

@keyframes st-drawer {
  from {
    opacity: 0;
    transform: translateY(10px) scale(0.985);
  }
}

.st__scrim {
  position: fixed;
  inset: 0;
  z-index: 65;
  padding: 0;
  border: 0;
  background: rgba(12, 14, 38, 0.32);
  backdrop-filter: blur(2px);
  -webkit-backdrop-filter: blur(2px);
  cursor: pointer;
  animation: ot-fade var(--ot-d-base) var(--ot-ease);
}

/* ---- The board's column ---- */

.st__canvas {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  align-content: start;
  gap: 10px;
  min-width: 0;
  padding: 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-lg);
  background: var(--ot-surface);
  box-shadow: var(--ot-shadow-sm);
  animation: ot-settle 520ms var(--ot-ease-out) 40ms both;
}

.st__tools {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  min-width: 0;
}

.st__spacer {
  flex: 1 1 auto;
}

.st__search {
  display: flex;
  flex: 1 1 200px;
  align-items: center;
  gap: 8px;
  min-width: 0;
  max-width: 320px;
  min-height: 38px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-2);
  color: var(--ot-text-muted);
  transition:
    border-color var(--ot-d-fast) var(--ot-ease),
    box-shadow var(--ot-d-fast) var(--ot-ease);
}

.st__search:focus-within {
  border-color: var(--ot-brand-400);
  box-shadow: var(--ot-ring);
}

.st__search input {
  flex: 1;
  min-width: 0;
  border: 0;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
  outline: none;
}

.st__toggle {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 36px;
  padding: 0 12px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-soft);
  white-space: nowrap;
  cursor: pointer;
  transition:
    background var(--ot-d-fast) var(--ot-ease),
    border-color var(--ot-d-fast) var(--ot-ease),
    color var(--ot-d-fast) var(--ot-ease);
}

.st__toggle:hover {
  color: var(--ot-text);
}

.st__toggle.is-on {
  border-color: var(--ot-brand-400);
  background: var(--ot-brand-50);
  color: var(--ot-brand-700);
}

.st__toggle--danger.is-on {
  border-color: #fda4af;
  background: #fff1f2;
  color: #be123c;
}

.st__toggle--warn {
  color: #b45309;
}

.st__count {
  min-width: 20px;
  padding: 0 6px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font-size: var(--ot-t-2xs);
  text-align: center;
}

.st__toggle--danger.is-on .st__count {
  background: #e11d48;
  color: #fff;
}

.st__match {
  display: inline-flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.st__match button {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  min-height: 30px;
  padding: 0 10px;
  border: 0;
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface-3);
  font: inherit;
  font-weight: 600;
  color: var(--ot-text-soft);
  cursor: pointer;
}

/* ---- A generated week under review ---- */

.st__review {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px 10px;
  padding: 10px 12px;
  border: 1px solid color-mix(in srgb, var(--ot-violet) 30%, transparent);
  border-radius: var(--ot-r-md);
  background: linear-gradient(
    120deg,
    color-mix(in srgb, var(--ot-violet) 12%, var(--ot-surface)),
    color-mix(in srgb, var(--ot-brand-500) 8%, var(--ot-surface))
  );
}

.st__review-icon {
  display: grid;
  flex: none;
  place-items: center;
  width: 36px;
  height: 36px;
  border-radius: 11px;
  background: linear-gradient(135deg, var(--ot-violet), var(--ot-brand-500));
  color: #fff;
  animation: st-twinkle 2.4s var(--ot-ease) infinite;
}

@keyframes st-twinkle {
  50% {
    transform: rotate(8deg) scale(1.06);
  }
}

.st__review-text {
  display: grid;
  flex: 1 1 220px;
  min-width: 0;
  font-size: var(--ot-t-xs);
  color: var(--ot-text-soft);
}

.st__review-text strong {
  font-size: var(--ot-t-sm);
  color: var(--ot-text);
}

.st__review-btn {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 36px;
  padding: 0 14px;
  border: 1px solid var(--ot-border);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
  font: inherit;
  font-size: var(--ot-t-xs);
  font-weight: 600;
  color: var(--ot-text-soft);
  white-space: nowrap;
  cursor: pointer;
}

.st__review-btn--go {
  border: 0;
  background: linear-gradient(120deg, var(--ot-brand-500), var(--ot-violet));
  color: #fff;
  box-shadow: 0 8px 18px -10px color-mix(in srgb, var(--ot-violet) 80%, transparent);
}

.st__review-btn:disabled {
  opacity: 0.55;
  cursor: not-allowed;
}

/* ---- The server's check of the unsaved week ---- */

.check {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 8px;
  padding: 8px 12px;
  border-radius: var(--ot-r-md);
  font-size: var(--ot-t-xs);
  font-weight: 600;
}

.check.is-good {
  background: color-mix(in srgb, var(--ot-emerald) 8%, var(--ot-surface));
  color: #065f46;
}

.check.is-bad {
  background: color-mix(in srgb, var(--ot-amber) 10%, var(--ot-surface));
  color: #92400e;
}

.check.is-busy,
.check.is-muted {
  background: var(--ot-surface-2);
  color: var(--ot-text-muted);
}

.check__text {
  flex: 0 1 auto;
  min-width: 0;
}

.check__rule {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 26px;
  padding: 0 10px;
  border: 1px solid color-mix(in srgb, var(--ot-amber) 35%, transparent);
  border-radius: var(--ot-r-pill);
  background: var(--ot-surface);
}

.check__delta {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 26px;
  margin-inline-start: auto;
  padding: 0 10px;
  border-radius: var(--ot-r-pill);
  font-weight: 600;
}

.check__delta.is-good {
  background: color-mix(in srgb, var(--ot-emerald) 14%, var(--ot-surface));
  color: #047857;
}

.check__delta.is-bad {
  background: #fff1f2;
  color: #be123c;
}

.check__spin {
  animation: ot-spin 0.9s linear infinite;
}

/* ---- Under the board ---- */

.board-loading {
  position: absolute;
  inset: 0;
  z-index: 5;
  display: grid;
  place-content: center;
  justify-items: center;
  gap: 12px;
  background: color-mix(in srgb, var(--ot-surface) 75%, transparent);
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
}

.board-loading__spinner {
  width: 34px;
  height: 34px;
  border: 3px solid var(--ot-surface-3);
  border-top-color: var(--ot-brand-500);
  border-radius: 50%;
  animation: ot-spin 800ms linear infinite;
}

.st__foot {
  display: flex;
  align-items: center;
  gap: 8px;
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
}

.st__foot.is-building {
  color: var(--ot-brand-700);
}

/* ---- The panel's own pieces ---- */

.st__pick {
  display: grid;
  justify-items: center;
  gap: 12px;
  padding: 44px 22px;
  font-size: var(--ot-t-sm);
  line-height: var(--ot-lh-base);
  color: var(--ot-text-muted);
  text-align: center;
}

.st__pick p {
  margin: 0;
  max-width: 260px;
}

.st__pick-art {
  display: grid;
  place-items: center;
  width: 66px;
  height: 66px;
  border-radius: 22px;
  background: var(--ot-brand-50);
  color: var(--ot-brand-500);
  font-size: var(--ot-t-xl);
  animation: st-bob 2.6s var(--ot-ease) infinite;
}

@keyframes st-bob {
  50% {
    transform: translateY(-6px);
  }
}

.scope {
  display: grid;
  grid-template-columns: minmax(0, 1fr);
  gap: 0.4rem;
  align-content: start;
}

.scope__label {
  display: flex;
  align-items: center;
  gap: 0.4rem;
  font-size: var(--ot-t-sm);
  font-weight: 600;
  color: var(--ot-text-muted);
}

/* College and department side by side where there is room for both, stacked
   where there is not. */
.scope__row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
  gap: 0.5rem;
}

.scope__field {
  position: relative;
  display: grid;
  grid-template-columns: minmax(0, 1fr);
}

.scope__select {
  inline-size: 100%;
  appearance: none;
  padding-block: 0.6rem;
  padding-inline: 0.85rem 2.1rem;
  border: 1px solid var(--ot-border);
  border-radius: 0.7rem;
  background: var(--ot-surface);
  color: var(--ot-text);
  font: inherit;
  font-size: var(--ot-t-sm);
  cursor: pointer;
  transition:
    border-color 0.18s ease,
    box-shadow 0.18s ease;
}

.scope__select:focus-visible {
  outline: none;
  border-color: var(--ot-brand-500);
  box-shadow: var(--ot-ring);
}

.scope__select:disabled {
  opacity: 0.6;
  cursor: not-allowed;
}

.scope__chev {
  position: absolute;
  inset-block-start: 50%;
  inset-inline-end: 0.8rem;
  transform: translateY(-50%);
  font-size: var(--ot-t-xs);
  color: var(--ot-text-muted);
  pointer-events: none;
}

.scope__hint {
  margin: 0;
  font-size: var(--ot-t-xs);
  line-height: var(--ot-lh-snug);
  color: var(--ot-text-muted);
  overflow-wrap: anywhere;
}

/* ---- On a phone: the board, a dock, and sheets ------------------------------------------- */

.st__dock {
  position: fixed;
  inset-inline: 10px;
  bottom: 10px;
  z-index: 67;
  display: grid;
  grid-auto-columns: minmax(0, 1fr);
  grid-auto-flow: column;
  gap: 2px;
  padding: 5px;
  border: 1px solid var(--ot-border);
  border-radius: 20px;
  background: color-mix(in srgb, var(--ot-surface) 90%, transparent);
  box-shadow: var(--ot-shadow-lg);
  backdrop-filter: blur(14px);
  -webkit-backdrop-filter: blur(14px);
}

.st__dock-btn {
  position: relative;
  display: grid;
  justify-items: center;
  align-content: center;
  gap: 2px;
  min-width: 0;
  min-height: 48px;
  padding: 4px 2px;
  border: 0;
  border-radius: 14px;
  background: transparent;
  font: inherit;
  font-size: var(--ot-t-2xs);
  font-weight: 600;
  color: var(--ot-text-muted);
  cursor: pointer;
}

.st__dock-btn i {
  font-size: var(--ot-t-md);
}

.st__dock-btn span {
  max-width: 100%;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}

.st__dock-btn.is-on {
  background: var(--ot-brand-50);
  color: var(--ot-brand-700);
}

.st__dock-btn small {
  position: absolute;
  top: 3px;
  inset-inline-end: 6px;
  min-width: 16px;
  padding: 0 4px;
  border-radius: var(--ot-r-pill);
  background: var(--ot-brand-500);
  font-size: var(--ot-t-2xs);
  line-height: var(--ot-lh-snug);
  color: #fff;
}

.st__dock-btn.is-critical small {
  background: #d03b3b;
}

.st__dock-btn.is-good small {
  background: #0ca30c;
}

.st.is-phone {
  padding-bottom: 78px;
}

.st.is-phone .st__body {
  grid-template-columns: minmax(0, 1fr);
}

.st.is-phone .st__canvas {
  grid-column: 1;
  padding: 10px;
}

.st.is-phone .st__explorer.is-floating,
.st.is-phone .st__panel.is-floating {
  top: auto;
  bottom: 74px;
  inset-inline: 8px;
  width: auto;
  height: min(72dvh, 620px);
  border-radius: 22px;
}

/* ---- The other layouts ---- */

/* Narrower: the explorer folds to a rail (its own state says so), the panel slims. */
.st.is-medium .st__body {
  --st-panel: 330px;
}

@media (max-width: 760px) {
  .st__actions {
    width: 100%;
  }

  .st__cmd span,
  .st__cmd kbd {
    display: none;
  }

  .st__search {
    max-width: none;
  }

  .st__toggle span:not(.st__count) {
    display: none;
  }

  .st__review-btn span {
    display: none;
  }
}

/* ====================== Transitions ====================== */

.swap-enter-active,
.swap-leave-active {
  transition:
    opacity var(--ot-d-base) var(--ot-ease),
    transform var(--ot-d-base) var(--ot-ease-out);
}

.swap-enter-from,
.swap-leave-to {
  opacity: 0;
  transform: translateY(-6px);
}

.fade-enter-active,
.fade-leave-active {
  transition: opacity var(--ot-d-slow) var(--ot-ease);
}

.fade-enter-from,
.fade-leave-to {
  opacity: 0;
}

@media (prefers-reduced-motion: reduce) {
  .st__head,
  .st__canvas,
  .st__explorer,
  .st__panel,
  .st__logo,
  .st__review-icon,
  .st__pick-art,
  .st.is-focus,
  .check__spin {
    animation: none;
  }
}
</style>
