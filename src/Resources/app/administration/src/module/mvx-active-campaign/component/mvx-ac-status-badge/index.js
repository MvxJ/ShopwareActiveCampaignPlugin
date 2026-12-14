import { badgeVariant, connectionVariant } from '../../sync-status';

/**
 * One badge for sync and connection statuses (dashboard, connection page, sync records, customer and
 * order tabs, grid columns).
 */
Shopware.Component.register('mvx-ac-status-badge', {
    template: `
<sw-label
    class="mvx-ac-status-badge"
    :variant="variant"
    appearance="pill"
    size="small"
>
    {{ label }}
</sw-label>`,

    props: {
        status: {
            type: String,
            required: false,
            default: null,
        },
        kind: {
            type: String,
            required: false,
            default: 'sync',
            validator: (value) => ['sync', 'connection'].includes(value),
        },
        givenUp: {
            type: Boolean,
            required: false,
            default: false,
        },
        active: {
            type: Boolean,
            required: false,
            default: true,
        },
    },

    computed: {
        variant() {
            return this.kind === 'connection' ? connectionVariant(this.status, this.active) : badgeVariant(this.status, this.givenUp);
        },

        label() {
            if (!this.status) {
                return this.$tc('mvx-active-campaign.status.none');
            }
            if (this.kind === 'connection') {
                return this.active
                    ? this.$tc(`mvx-active-campaign.connection.status.${this.status}`)
                    : this.$tc('mvx-active-campaign.status.inactive');
            }

            return this.$tc(`mvx-active-campaign.status.${this.givenUp ? 'givenUp' : this.status}`);
        },
    },
});
