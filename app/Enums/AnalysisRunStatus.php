<?php

namespace App\Enums;

/**
 * The lifecycle status of an Analysis Run as it moves through the pipeline.
 */
enum AnalysisRunStatus: string
{
    case Queued = 'queued';
    case Reading = 'reading';
    case Mapping = 'mapping';
    case Diagramming = 'diagramming';
    case Complete = 'complete';
    case Failed = 'failed';
}
