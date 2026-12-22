<?php

namespace App\Enums;

/** Permissions are added with the milestone that first checks them. */
enum PermissionName: string
{
    case ViewTeam = 'team.view';
    case ManageUsers = 'users.manage';
    case EraseCustomers = 'customers.erase';
    case ManageProjects = 'projects.manage';
    case ManagePartners = 'partners.manage';
    case ApproveCommissions = 'commissions.approve';
    case ManageBookingDocuments = 'booking_documents.manage';
    case ManageMasterData = 'master_data.manage';
    case ImportLeads = 'leads.import';
    case ManageIntegrations = 'integrations.manage';
    case ManageMarketing = 'marketing.manage';
    case ManageSettings = 'settings.manage';
    case ViewAudit = 'audit.view';
    case ViewStyleguide = 'styleguide.view';
}
