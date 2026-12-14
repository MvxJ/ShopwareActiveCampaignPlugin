/**
 * Shared constants and labels of the field mapping components.
 */
export const FIELD_TYPES = ['text', 'textarea', 'date', 'datetime', 'dropdown', 'multiselect', 'radio', 'checkbox', 'hidden', 'number', 'currency'];

export const OPTION_TYPES = ['dropdown', 'multiselect', 'radio', 'checkbox'];

export const CONSTANT = '__constant';

/** transformation type => option keys */
export const TRANSFORMATIONS = {
    dateFormat: ['format'],
    lowercase: [],
    uppercase: [],
    trim: [],
    truncate: ['length'],
    valueMap: ['map', 'default'],
    boolean: ['true', 'false'],
    fallback: ['value'],
    join: ['separator'],
};

function humanize(name) {
    const words = name.replace(/([a-z0-9])([A-Z])/g, '$1 $2').replace(/[_-]+/g, ' ').toLowerCase();

    return words.charAt(0).toUpperCase() + words.slice(1);
}

/**
 * Label of a source of the catalog: group plus custom field label or the humanized path.
 */
export function sourceLabel(source, tc) {
    if (!source) {
        return '';
    }
    const group = tc(`mvx-active-campaign.fieldMapping.group.${source.group}`);
    const name = source.label || humanize(source.path.split('.').pop());

    return `${group}: ${name}`;
}

export function fieldLabel(field) {
    if (!field) {
        return '';
    }

    // custom fields of deals and accounts have no personalization tag
    return field.perstag ? `${field.title} (%${field.perstag}%, ${field.type})` : `${field.title} (${field.type})`;
}
