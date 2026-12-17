export default () => {
    const { Extension } = window.FilamentRichEditor.tiptap.core;
    const defaultSpacing = '1.15';
    const unmarkedSpacing = '1.5';
    const options = new Set(['1.0', '1.15', '1.5', '2.0', '3.0']);
    const legacy = { default: '1.5', none: '1.0', compact: '1.15', relaxed: '2.0' };
    const normalize = value => {
        const candidate = legacy[value] ?? value;
        return options.has(candidate) ? candidate : unmarkedSpacing;
    };

    return Extension.create({
        name: 'artistTextSpacing',
        addGlobalAttributes() {
            return [{
                types: ['paragraph', 'heading'],
                attributes: {
                    artistSpacing: {
                        default: defaultSpacing,
                        // Missing HTML attributes keep their historical
                        // meaning; fresh schema nodes use the new default.
                        parseHTML: element => normalize(element.getAttribute('data-artist-line-spacing')),
                        renderHTML: attributes => {
                            const value = normalize(attributes.artistSpacing ?? defaultSpacing);
                            return value === unmarkedSpacing ? {} : { 'data-artist-line-spacing': value };
                        },
                    },
                },
            }];
        },
    });
};
