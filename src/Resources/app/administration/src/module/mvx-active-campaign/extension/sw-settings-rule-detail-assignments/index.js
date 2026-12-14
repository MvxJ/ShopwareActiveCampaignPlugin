const { Criteria } = Shopware.Data;

/**
 * Lists the ActiveCampaign tag rules of a rule on its "Assignments" tab.
 */
Shopware.Component.override('sw-settings-rule-detail-assignments', {
    computed: {
        associationEntitiesConfig() {
            const ruleId = this.rule.id;

            return [
                ...this.$super('associationEntitiesConfig'),
                {
                    id: 'activecampaign_tag_rule',
                    notAssignedDataTotal: 0,
                    allowAdd: false,
                    entityName: 'activecampaign_tag_rule',
                    label: 'mvx-active-campaign.tags.assignmentLabel',
                    criteria: () => {
                        const criteria = new Criteria(1, this.associationLimit || 5);
                        criteria.addFilter(Criteria.equals('ruleId', ruleId));
                        criteria.addAssociation('connection');

                        return criteria;
                    },
                    gridColumns: [
                        {
                            property: 'tagName',
                            label: 'mvx-active-campaign.tags.columnTag',
                            rawData: true,
                            sortable: true,
                        },
                        {
                            property: 'connection.name',
                            label: 'mvx-active-campaign.tags.columnConnection',
                            rawData: true,
                            sortable: false,
                        },
                        {
                            property: 'action',
                            label: 'mvx-active-campaign.tags.columnAction',
                            rawData: true,
                            sortable: true,
                        },
                    ],
                },
            ];
        },
    },
});
