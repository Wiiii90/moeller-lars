export default () => {
    const { Node } = window.FilamentRichEditor.tiptap.core;

    return Node.create({
        name: 'artistVideo',
        group: 'block',
        atom: true,
        selectable: true,
        addAttributes() {
            return { id: { default: null, rendered: false } };
        },
        parseHTML() {
            return [{
                tag: 'div[data-artist-video-id]',
                getAttrs: node => {
                    const id = node.getAttribute('data-artist-video-id');
                    return /^[1-9]\d{0,15}$/.test(id ?? '') && Number.isSafeInteger(Number(id)) ? { id } : false;
                },
            }];
        },
        renderHTML({ node }) {
            return ['div', { 'data-artist-video-id': node.attrs.id, contenteditable: 'false' }];
        },
    });
};
