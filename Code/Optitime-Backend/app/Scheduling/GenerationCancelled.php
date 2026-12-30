<?php

namespace App\Scheduling;

/**
 * Thrown out of an engine's progress report when the run is no longer
 * wanted: whoever asked for the week stopped it. The engines report their
 * progress often (every lecture placed, every move tried), so the run ends
 * within a second or so wherever it is, and nothing of it is kept.
 */
final class GenerationCancelled extends \RuntimeException {}
