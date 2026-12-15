<?php

declare(strict_types=1);

namespace Mvx\ActiveCampaign\Privacy\Consent;

/**
 * The consents (and the other legal basis) the plugin relies on. Each consent is read from its
 * source of truth (documentation and export only).
 *
 *  - newsletter: Shopware's newsletter recipient (status, confirmedAt); ActiveCampaign list statuses
 *    follow it (local copy in activecampaign_remote_contact.list_statuses);
 *  - tracking: the cookie group "ActiveCampaign" or the Store API context, decided in the visitor's
 *    browser and never stored per visitor on the server;
 *  - forms_embed: the cookie entry for embedded ActiveCampaign forms;
 *  - list_preference: per-list choices of a customer on top of the newsletter consent (account page,
 *    Store API, signup checkbox, ActiveCampaign unsubscribes of manageable lists), proof in
 *    activecampaign_list_preference (time, source, consent text);
 *  - form: consent checkbox of a CMS form, proof in activecampaign_form_submission (time, consent text);
 *  - product_alert: consent to one product alert (back in stock, price drop), proof in
 *    activecampaign_product_alert (time, confirmation, source); it is not a marketing consent;
 *  - sms, whatsapp: consent to messages on that channel, separate from the e-mail consent (signup
 *    checkboxes, account page, Store API, CMS forms; withdrawals also from ActiveCampaign), proof in
 *    activecampaign_channel_consent (time, source, consent text and its hash, phone, history);
 *  - other_legal_basis: lists, flows and carts the merchant configured without consent (logged).
 */
enum ConsentType: string
{
    case Newsletter = 'newsletter';
    case Tracking = 'tracking';
    case FormsEmbed = 'forms_embed';
    case Form = 'form';
    case ListPreference = 'list_preference';
    case ProductAlert = 'product_alert';
    case Sms = 'sms';
    case WhatsApp = 'whatsapp';
    case OtherLegalBasis = 'other_legal_basis';
}
