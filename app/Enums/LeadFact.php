<?php

namespace App\Enums;

/** What leads can be split by in the reports. App\Queries\LeadFacts says how each is worked out. */
enum LeadFact: string
{
    case Project = 'by_project';
    case Source = 'by_source';
    case Person = 'by_person';
    case Reason = 'reason';
    case Stage = 'stage';
    case Band = 'band';
    case Bhk = 'bhk';
    case Response = 'response';
    case FollowUps = 'follow_ups';
    case Reached = 'reached';
    case Place = 'place';
    case Objection = 'objection';
    case Campaign = 'campaign';
}
