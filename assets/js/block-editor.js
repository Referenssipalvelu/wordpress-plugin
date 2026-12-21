(function(blocks, element, components, i18n, blockEditor, serverSideRender, apiFetch) {
    'use strict';

    var registerBlockType = blocks.registerBlockType;
    var el = element.createElement;
    var useState = element.useState;
    var useEffect = element.useEffect;
    var PanelBody = components.PanelBody;
    var TextControl = components.TextControl;
    var SelectControl = components.SelectControl;
    var RangeControl = components.RangeControl;
    var ToggleControl = components.ToggleControl;
    var CheckboxControl = components.CheckboxControl;
    var FormTokenField = components.FormTokenField;
    var Notice = components.Notice;
    var Disabled = components.Disabled;
    var __ = i18n.__;
    var InspectorControls = blockEditor.InspectorControls;
    var useBlockProps = blockEditor.useBlockProps;
    // wp.serverSideRender IS the component itself (or an ES module default).
    var ServerSideRender = serverSideRender && serverSideRender.default ? serverSideRender.default : serverSideRender;

    // Text domain is written out in every __() call (no variable): wp i18n
    // make-pot only extracts calls whose domain is a string literal.

    // The four filter groups, in the order the panel shows them.
    var GROUPS = ['products', 'services', 'custom_category_1', 'custom_category_2'];

    // Block attribute holding the owner's fixed ids for each group.
    var GROUP_ATTRIBUTES = {
        products: 'products',
        services: 'services',
        custom_category_1: 'customCategory1',
        custom_category_2: 'customCategory2'
    };

    var hasOwn = Object.prototype.hasOwnProperty;

    /**
     * Group label when the categories route gives none.
     */
    function fallbackGroupLabel(group) {
        switch (group) {
            case 'products':
                return __('Products', 'refservice-references');
            case 'services':
                return __('Services', 'refservice-references');
            case 'custom_category_1':
                return __('Category 1', 'refservice-references');
            default:
                return __('Category 2', 'refservice-references');
        }
    }

    /**
     * Label of a group from the categories response, or the fallback.
     */
    function groupLabel(categories, group) {
        var data = categories && categories[group];
        if (data && typeof data.label === 'string' && data.label !== '') {
            return data.label;
        }
        return fallbackGroupLabel(group);
    }

    /**
     * Items of a group, or null when the group is missing or disabled.
     */
    function groupItems(categories, group) {
        var data = categories && categories[group];
        if (!data || !Array.isArray(data.items)) {
            return null;
        }
        return data.items;
    }

    // One request per language, shared by every block in the editor. A failed
    // request is forgotten, so the next block that mounts tries again.
    var categoryRequests = {};

    /**
     * Language passed to the categories route: only a plausible code, so a
     * half-typed language field does not cause failing requests.
     */
    function requestLanguage(language) {
        return typeof language === 'string' && /^[a-zA-Z]{2,3}([_-][a-zA-Z0-9]{2,8})?$/.test(language) ? language : '';
    }

    function fetchCategories(language) {
        if (!categoryRequests[language]) {
            var path = '/refservice/v1/categories' + (language ? '?language=' + encodeURIComponent(language) : '');
            categoryRequests[language] = apiFetch({ path: path }).catch(function(error) {
                delete categoryRequests[language];
                throw error;
            });
        }
        return categoryRequests[language];
    }

    /**
     * Categories for the pickers: undefined while loading, false when the
     * route failed, otherwise the API's /categories payload.
     */
    function useCategories(language) {
        var state = useState(undefined);
        var categories = state[0];
        var setCategories = state[1];
        var code = requestLanguage(language);

        useEffect(function() {
            var active = true;
            setCategories(undefined);
            fetchCategories(code).then(function(data) {
                if (active) {
                    setCategories(data && typeof data === 'object' ? data : false);
                }
            }, function() {
                if (active) {
                    setCategories(false);
                }
            });
            return function() {
                active = false;
            };
        }, [code]);

        return categories;
    }

    /**
     * Split a stored CSV id string into trimmed, non-empty ids.
     */
    function splitIds(value) {
        if (typeof value !== 'string' || value === '') {
            return [];
        }
        return value.split(',').map(function(id) {
            return id.trim();
        }).filter(function(id) {
            return id !== '';
        });
    }

    /**
     * Suggestion labels for a group's items: the name, or "Name (#id)" when
     * another item has the same name.
     */
    function itemLabels(items) {
        var nameCounts = {};
        var labels = [];
        var idByLabel = {};
        var idByFolded = {};
        var foldedCounts = {};
        var labelById = {};

        items.forEach(function(item) {
            var name = String(item.name);
            nameCounts[name] = (nameCounts[name] || 0) + 1;
        });

        items.forEach(function(item) {
            var id = String(item.id);
            var name = String(item.name);
            var label = nameCounts[name] > 1 ? name + ' (#' + id + ')' : name;
            var folded = foldLabel(label);
            labels.push(label);
            idByLabel[label] = id;
            labelById[id] = label;
            foldedCounts[folded] = (foldedCounts[folded] || 0) + 1;
            idByFolded[folded] = id;
        });

        // A case-insensitive match is used only when it names one item.
        Object.keys(foldedCounts).forEach(function(folded) {
            if (foldedCounts[folded] > 1) {
                delete idByFolded[folded];
            }
        });

        return { labels: labels, idByLabel: idByLabel, idByFolded: idByFolded, labelById: labelById };
    }

    /**
     * A label for case-insensitive lookup: trimmed and lower-cased.
     */
    function foldLabel(text) {
        return String(text).trim().toLowerCase();
    }

    /**
     * Picker for one group's ids. Shows names and stores the same CSV id
     * string as the old text field. Ids with no matching item stay visible
     * as their raw id, so nothing saved is lost.
     */
    function idPicker(group, categories, value, onChange) {
        var lookup = itemLabels(groupItems(categories, group));
        var tokens = splitIds(value).map(function(id) {
            return hasOwn.call(lookup.labelById, id) ? lookup.labelById[id] : id;
        });

        return el(FormTokenField, {
            label: groupLabel(categories, group),
            value: tokens,
            suggestions: lookup.labels,
            __experimentalExpandOnFocus: true,
            onChange: function(newTokens) {
                var ids = [];
                newTokens.forEach(function(token) {
                    var text = typeof token === 'string' ? token : (token && token.value ? String(token.value) : '');
                    var id = '';
                    if (hasOwn.call(lookup.idByLabel, text)) {
                        id = lookup.idByLabel[text];
                    } else if (hasOwn.call(lookup.idByFolded, foldLabel(text))) {
                        id = lookup.idByFolded[foldLabel(text)];
                    } else if (/^\d+$/.test(text.trim())) {
                        id = text.trim();
                    }
                    if (id !== '' && ids.indexOf(id) === -1) {
                        ids.push(id);
                    }
                });
                onChange(ids.join(','));
            }
        });
    }

    /**
     * Plain text field for one group's ids (the 2.0.1 control), used while
     * the categories load, when the route fails or the group is disabled.
     */
    function idTextField(group, value, onChange) {
        var labels = {
            products: __('Product IDs', 'refservice-references'),
            services: __('Service IDs', 'refservice-references'),
            custom_category_1: __('Custom Category 1 IDs', 'refservice-references'),
            custom_category_2: __('Custom Category 2 IDs', 'refservice-references')
        };
        var help = {
            products: __('Comma-separated product IDs (e.g., 1,2,3)', 'refservice-references'),
            services: __('Comma-separated service IDs (e.g., 1,2)', 'refservice-references'),
            custom_category_1: __('Comma-separated category IDs', 'refservice-references'),
            custom_category_2: __('Comma-separated category IDs', 'refservice-references')
        };
        return el(TextControl, {
            label: labels[group],
            value: value || '',
            onChange: onChange,
            help: help[group]
        });
    }

    /**
     * Checkboxes for the groups the panel shows. An empty filterGroups means
     * every group; the last checked group cannot be unchecked.
     */
    function groupCheckboxes(categories, filterGroups, setAttributes) {
        var selected = Array.isArray(filterGroups) && filterGroups.length ? filterGroups : GROUPS;

        var checkboxes = GROUPS.map(function(group) {
            var checked = selected.indexOf(group) !== -1;
            return el(CheckboxControl, {
                key: group,
                label: groupLabel(categories, group),
                checked: checked,
                disabled: checked && selected.length === 1,
                onChange: function(isChecked) {
                    var next = GROUPS.filter(function(candidate) {
                        if (candidate === group) {
                            return isChecked;
                        }
                        return selected.indexOf(candidate) !== -1;
                    });
                    if (!next.length) {
                        return;
                    }
                    setAttributes({ filterGroups: next.length === GROUPS.length ? [] : next });
                }
            });
        });

        // A fieldset rather than BaseControl, whose label would point at no
        // single input.
        return el('fieldset', { className: 'components-base-control refservice-block-groups' },
            el('legend', { className: 'components-base-control__label' }, __('Filter groups', 'refservice-references')),
            checkboxes,
            el('p', { className: 'components-base-control__help' }, __('The groups visitors can filter by.', 'refservice-references'))
        );
    }

    /**
     * Controls of the "Visitor filters" panel.
     */
    function visitorFilterControls(attributes, setAttributes, categories) {
        var controls = [
            el(ToggleControl, {
                key: 'showFilters',
                label: __('Show visitor filters', 'refservice-references'),
                help: __('Visitors can filter, search, sort and page the list.', 'refservice-references'),
                checked: !!attributes.showFilters,
                onChange: function(value) {
                    setAttributes({ showFilters: !!value });
                }
            })
        ];

        if (!attributes.showFilters) {
            return controls;
        }

        if (typeof attributes.limit === 'number') {
            controls.push(el(Notice, {
                key: 'limitNotice',
                status: 'warning',
                isDismissible: false
            }, __('The limit is ignored while visitor filters are on.', 'refservice-references')));
        }

        controls.push(
            el(ToggleControl, {
                key: 'showSearch',
                label: __('Show search', 'refservice-references'),
                checked: attributes.showSearch !== false,
                onChange: function(value) {
                    setAttributes({ showSearch: !!value });
                }
            }),
            el(ToggleControl, {
                key: 'showSort',
                label: __('Show sort', 'refservice-references'),
                checked: attributes.showSort !== false,
                onChange: function(value) {
                    setAttributes({ showSort: !!value });
                }
            }),
            el('div', { key: 'filterGroups' }, groupCheckboxes(categories, attributes.filterGroups, setAttributes)),
            el(SelectControl, {
                key: 'match',
                label: __('Match', 'refservice-references'),
                value: attributes.match === 'all' ? 'all' : 'any',
                options: [
                    { label: __('Any selected option', 'refservice-references'), value: 'any' },
                    { label: __('All selected options', 'refservice-references'), value: 'all' }
                ],
                onChange: function(value) {
                    setAttributes({ match: value === 'all' ? 'all' : 'any' });
                }
            }),
            el(RangeControl, {
                key: 'perPage',
                label: __('References per page', 'refservice-references'),
                value: typeof attributes.perPage === 'number' ? attributes.perPage : undefined,
                onChange: function(value) {
                    setAttributes({ perPage: typeof value === 'number' ? value : undefined });
                },
                allowReset: true,
                min: 1,
                max: 50,
                help: __('Leave empty to use the site default.', 'refservice-references')
            })
        );

        return controls;
    }

    registerBlockType('refservice/references', {
        title: __('Referenssipalvelu References', 'refservice-references'),
        icon: 'portfolio',
        category: 'widgets',
        description: __('Display your Referenssipalvelu references with filters and customizable layout.', 'refservice-references'),
        attributes: {
            limit: {
                type: 'number'
            },
            layout: {
                type: 'string'
            },
            columns: {
                type: 'number',
                default: 3
            },
            products: {
                type: 'string',
                default: ''
            },
            services: {
                type: 'string',
                default: ''
            },
            customCategory1: {
                type: 'string',
                default: ''
            },
            customCategory2: {
                type: 'string',
                default: ''
            },
            language: {
                type: 'string',
                default: ''
            },
            showFilters: {
                type: 'boolean',
                default: false
            },
            showSearch: {
                type: 'boolean',
                default: true
            },
            showSort: {
                type: 'boolean',
                default: true
            },
            filterGroups: {
                type: 'array',
                items: { type: 'string' },
                default: []
            },
            match: {
                type: 'string',
                default: 'any'
            },
            perPage: {
                type: 'number'
            },
            showTags: {
                type: 'boolean',
                default: true
            },
            defaultSort: {
                type: 'string',
                default: 'date_desc'
            }
        },
        edit: function(props) {
            var attributes = props.attributes;
            var setAttributes = props.setAttributes;
            var limit = attributes.limit;
            var layout = attributes.layout;
            var columns = attributes.columns;
            var categories = useCategories(attributes.language);

            var groupFields = GROUPS.map(function(group) {
                var attribute = GROUP_ATTRIBUTES[group];
                var onChange = function(value) {
                    var update = {};
                    update[attribute] = value;
                    setAttributes(update);
                };
                var field = categories && FormTokenField && groupItems(categories, group)
                    ? idPicker(group, categories, attributes[attribute], onChange)
                    : idTextField(group, attributes[attribute], onChange);
                return el('div', { key: group, className: 'refservice-block-id-field' }, field);
            });

            var preview = el(ServerSideRender, {
                block: 'refservice/references',
                attributes: attributes
            });

            // apiVersion 2: the edit component must supply the block wrapper
            // props itself (selection, focus, toolbar anchoring).
            return el('div', useBlockProps({ className: 'refservice-block-editor' }),
                el(InspectorControls, {},
                    el(PanelBody, { title: __('Display Settings', 'refservice-references'), initialOpen: true },
                        el(RangeControl, {
                            label: __('Number of References', 'refservice-references'),
                            value: typeof limit === 'number' ? limit : undefined,
                            onChange: function(value) {
                                setAttributes({ limit: typeof value === 'number' ? value : undefined });
                            },
                            allowReset: true,
                            min: 1,
                            max: 50,
                            help: __('Leave empty to show all references', 'refservice-references')
                        }),
                        el(SelectControl, {
                            label: __('Layout', 'refservice-references'),
                            // Unset means the site-wide default layout from
                            // Settings > Referenssipalvelu References applies.
                            value: layout || '',
                            options: [
                                { label: __('Site default', 'refservice-references'), value: '' },
                                { label: __('Grid', 'refservice-references'), value: 'grid' },
                                { label: __('List', 'refservice-references'), value: 'list' },
                                { label: __('Carousel', 'refservice-references'), value: 'carousel' }
                            ],
                            onChange: function(value) {
                                setAttributes({ layout: value || undefined });
                            }
                        }),
                        (layout === 'grid' || layout === 'carousel' || !layout) && el(RangeControl, {
                            label: __('Columns', 'refservice-references'),
                            value: columns || 3,
                            onChange: function(value) {
                                setAttributes({ columns: value });
                            },
                            min: 1,
                            max: 4
                        }),
                        el(SelectControl, {
                            label: __('Sort order', 'refservice-references'),
                            value: attributes.defaultSort || 'date_desc',
                            options: [
                                { label: __('Newest first', 'refservice-references'), value: 'date_desc' },
                                { label: __('Oldest first', 'refservice-references'), value: 'date_asc' },
                                { label: __('Customer A to Z', 'refservice-references'), value: 'customer_asc' },
                                { label: __('Customer Z to A', 'refservice-references'), value: 'customer_desc' }
                            ],
                            onChange: function(value) {
                                setAttributes({ defaultSort: value || 'date_desc' });
                            }
                        }),
                        el(ToggleControl, {
                            label: __('Show tags', 'refservice-references'),
                            checked: attributes.showTags !== false,
                            onChange: function(value) {
                                setAttributes({ showTags: !!value });
                            }
                        })
                    ),
                    el(PanelBody, { title: __('Visitor filters', 'refservice-references'), initialOpen: false },
                        visitorFilterControls(attributes, setAttributes, categories)
                    ),
                    el(PanelBody, { title: __('Filter Settings', 'refservice-references'), initialOpen: false },
                        groupFields,
                        el(TextControl, {
                            label: __('Language Code', 'refservice-references'),
                            value: attributes.language || '',
                            onChange: function(value) {
                                setAttributes({ language: value });
                            },
                            help: __('Language code (e.g., en, fi). Leave empty for auto-detection.', 'refservice-references')
                        })
                    )
                ),
                el('div', { className: 'refservice-block-preview-wrapper' },
                    // The panel's form and page links would navigate away
                    // from the editor, so that preview takes no input.
                    attributes.showFilters && Disabled ? el(Disabled, {}, preview) : preview
                )
            );
        },
        save: function() {
            // Server-side rendering
            return null;
        }
    });
})(
    window.wp.blocks,
    window.wp.element,
    window.wp.components,
    window.wp.i18n,
    window.wp.blockEditor,
    window.wp.serverSideRender,
    window.wp.apiFetch
);
