<?php

declare(strict_types=1);

namespace MauticPlugin\FeerCampaignBundle\Service;

use Mautic\LeadBundle\Entity\Lead;
use Mautic\LeadBundle\Helper\TokenHelper;

/**
 * Podstawianie tokenów {contactfield=…} (także z wartością domyślną {contactfield=pole|domyślna}).
 */
class ContactTokens
{
    public function render(string $content, Lead $lead): string
    {
        if (!str_contains($content, '{contactfield=')) {
            return $content;
        }

        $fields       = $lead->getProfileFields();
        $fields['id'] = $lead->getId();

        return (string) TokenHelper::findLeadTokens($content, $fields, true);
    }
}
