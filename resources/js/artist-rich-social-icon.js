import catalogue from '../social-icons/catalogue.json' with { type: 'json' };

export default () => {
    const { core, pmState, pmView } = window.FilamentRichEditor.tiptap;
    const { Node } = core;
    const { Plugin } = pmState;
    const { Decoration, DecorationSet } = pmView;

    return Node.create({
        name: 'artistSocialIcon',
        inline: true,
        group: 'inline',
        atom: true,
        selectable: true,

        addProseMirrorPlugins() {
            const type = this.name;

            return [new Plugin({
                props: {
                    decorations(state) {
                        const { from, to } = state.selection;
                        if (from === to) return null;

                        // This inline atom has no selectable text of its own.
                        // Paint the same range for drag and keyboard selection.
                        const highlights = [];
                        state.doc.nodesBetween(from, to, (node, pos) => {
                            if (node.type.name === type) {
                                highlights.push(Decoration.node(pos, pos + node.nodeSize, {
                                    class: 'artist-social-icon--selected',
                                }));
                            }
                        });

                        return highlights.length ? DecorationSet.create(state.doc, highlights) : null;
                    },
                },
            })];
        },

        addAttributes() {
            return {
                platform: { default: null },
                decorative: { default: false },
                brandColors: { default: false },
            };
        },

        parseHTML() {
            return [{
                tag: 'span[data-artist-social-icon]',
                getAttrs: element => {
                    const platform = element.getAttribute('data-artist-social-icon');
                    return Object.hasOwn(catalogue, platform)
                        ? {
                            platform,
                            decorative: element.getAttribute('data-artist-icon-decorative') === 'true',
                            brandColors: element.getAttribute('data-artist-icon-color') === 'brand',
                        }
                        : false;
                },
            }];
        },

        renderHTML({ node }) {
            const { platform, decorative, brandColors } = node.attrs;
            if (!Object.hasOwn(catalogue, platform)) return ['span', {}];

            const attributes = { 'data-artist-social-icon': platform };
            if (brandColors) attributes['data-artist-icon-color'] = 'brand';
            return decorative
                ? ['span', { ...attributes, 'data-artist-icon-decorative': 'true', 'aria-hidden': 'true' }]
                : ['span', { ...attributes, role: 'img', 'aria-label': catalogue[platform] }];
        },

        renderText({ node }) {
            return node.attrs.decorative ? '' : (catalogue[node.attrs.platform] ?? '');
        },
    });
};
