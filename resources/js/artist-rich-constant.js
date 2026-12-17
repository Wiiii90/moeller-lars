export default function reference(name, { tag, inline }) {
    const { Node } = window.FilamentRichEditor.tiptap.core;
    return Node.create({
        name,
        group: inline ? 'inline' : 'block',
        inline,
        atom: true,
        selectable: true,
        addAttributes() {
            return { id: { default: null, rendered: false }, label: { default: '', rendered: false } };
        },
        parseHTML() {
            return [{
                tag: tag + '[data-artist-constant]',
                getAttrs(element) {
                    const id = element.getAttribute('data-artist-constant');
                    if (!/^[a-z0-9_-]{1,60}$/.test(id ?? '')) return false;
                    return { id, label: element.getAttribute('data-artist-constant-label') ?? '' };
                },
            }];
        },
        renderHTML({ node }) {
            return [
                tag,
                { 'data-artist-constant': node.attrs.id, 'data-artist-constant-label': node.attrs.label, contenteditable: 'false' },
                node.attrs.label,
            ];
        },
    });
}
