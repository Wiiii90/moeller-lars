<?php

declare(strict_types=1);

/**
 * Versioned, build-time correction of Filament's *existing* modal scroll lock.
 *
 * Patch the single Filament Support runtime before "filament:upgrade" publishes
 * its assets. Never register a second Alpine modal implementation or runtime
 * scroll-lock listener in application JavaScript.
 *
 * Update and revalidate this patch when upgrading filament/support.
 */
$root = dirname(__DIR__);
$lockPath = $root.'/composer.lock';
$bundlePath = $root.'/vendor/filament/support/dist/index.js';

$lock = json_decode((string) file_get_contents($lockPath), true, 512, JSON_THROW_ON_ERROR);
$support = array_values(array_filter(
    $lock['packages'] ?? [],
    static fn (array $package): bool => ($package['name'] ?? null) === 'filament/support',
));

// Keep the current staged version usable until the coordinated lock update.
$reviewed = [
    'v5.7.6' => ['039c3594d527f39f311c3bb9d44632045f6dc033', ['nr', 'kr', 'Ns', 'js', 'qo']],
    'v5.12.1' => ['c88d2447cef8f238dfdc8e030214c1067931beab', ['ui', 'Ui', 'cc', 'fc', 'Cs']],
];

if (count($support) !== 1 || ! isset($reviewed[$support[0]['version']])) {
    fwrite(STDERR, "Filament modal scroll-lock patch: unsupported filament/support version. Review the upstream implementation before upgrading.\n");
    exit(1);
}

[$reviewedBlob, $symbols] = $reviewed[$support[0]['version']];

// The native acquire/release implementation is unchanged semantically in
// 5.12.1; only its distributed identifiers differ. Preserve the surrounding
// native modal lifecycle (including the new destruction and focus guards).
$original = match ($support[0]['version']) {
    'v5.7.6' => <<<'JS'
var nr=0,kr=null,Ns=()=>{if(nr===0){let e=document.documentElement.style.overflow,t=document.documentElement.style.paddingRight,r=window.innerWidth-document.documentElement.clientWidth,n=window.getComputedStyle(document.documentElement).scrollbarGutter;document.documentElement.style.overflow="hidden",n&&n!=="auto"?kr=()=>{document.documentElement.style.overflow=e}:(document.documentElement.style.paddingRight=`${r}px`,kr=()=>{document.documentElement.style.overflow=e,document.documentElement.style.paddingRight=t})}nr++},js=()=>{nr!==0&&(nr--,nr===0&&(kr?.(),kr=null))},qo=
JS,
    'v5.12.1' => <<<'JS'
var ui=0,Ui=null,cc=()=>{if(ui===0){let t=document.documentElement.style.overflow,e=document.documentElement.style.paddingRight,r=window.innerWidth-document.documentElement.clientWidth,n=window.getComputedStyle(document.documentElement).scrollbarGutter;document.documentElement.style.overflow="hidden",n&&n!=="auto"?Ui=()=>{document.documentElement.style.overflow=t}:(document.documentElement.style.paddingRight=`${r}px`,Ui=()=>{document.documentElement.style.overflow=t,document.documentElement.style.paddingRight=e})}ui++},fc=()=>{ui!==0&&(ui--,ui===0&&(Ui?.(),Ui=null))},Cs=
JS,
};

$template = <<<'JS'
var __LOCK_COUNT__=0,__RESTORE_SCROLL__=null,__ACQUIRE_SCROLL__=()=>{
    if(__LOCK_COUNT__===0){
        const root=document.documentElement;
        const body=document.body;
        const x=window.scrollX;
        const y=window.scrollY;
        const originalHeight=root.scrollHeight;
        const hadVerticalScrollbar=originalHeight>root.clientHeight;
        const original={
            rootOverflow:root.style.overflow,
            rootOverflowX:root.style.overflowX,
            rootOverflowY:root.style.overflowY,
            rootMinHeight:root.style.minHeight,
            bodyPosition:body.style.position,
            bodyTop:body.style.top,
            bodyLeft:body.style.left,
            bodyWidth:body.style.width
        };
        // On a short page there is no document scroll position to freeze.
        // Keep the body in flow: fixing/unfixing it creates a transient
        // document-height change (and a one-frame width/scroll jump on close).
        if(!hadVerticalScrollbar){
            root.style.overflow="hidden";
            __RESTORE_SCROLL__=()=>{root.style.overflow=original.rootOverflow;root.style.overflowX=original.rootOverflowX;root.style.overflowY=original.rootOverflowY};
        }else{
            const holdPosition=()=>{
                if(window.scrollX!==x||window.scrollY!==y){
                    window.scrollTo({left:x,top:y,behavior:"instant"});
                }
            };
            root.style.minHeight=`${originalHeight}px`;
            root.style.overflowX="hidden";
            root.style.overflowY="scroll";
            body.style.position="fixed";
            body.style.top=`-${y}px`;
            body.style.left=`-${x}px`;
            body.style.width="100%";
            window.addEventListener("scroll",holdPosition,{passive:true});
            __RESTORE_SCROLL__=()=>{
                window.removeEventListener("scroll",holdPosition);
                root.style.overflow=original.rootOverflow;
                root.style.overflowX=original.rootOverflowX;
                root.style.overflowY=original.rootOverflowY;
                root.style.minHeight=original.rootMinHeight;
                body.style.position=original.bodyPosition;
                body.style.top=original.bodyTop;
                body.style.left=original.bodyLeft;
                body.style.width=original.bodyWidth;
                window.scrollTo({left:x,top:y,behavior:"instant"});
            };
        }
    }
    __LOCK_COUNT__++;
},__RELEASE_SCROLL__=()=>{
    if(__LOCK_COUNT__===0)return;
    __LOCK_COUNT__--;
    if(__LOCK_COUNT__===0){__RESTORE_SCROLL__?.();__RESTORE_SCROLL__=null}
},__NEXT_DECLARATION__=
JS;

$replacement = strtr($template, array_combine(
    ['__LOCK_COUNT__', '__RESTORE_SCROLL__', '__ACQUIRE_SCROLL__', '__RELEASE_SCROLL__', '__NEXT_DECLARATION__'],
    $symbols,
));

$bundle = @file_get_contents($bundlePath);
if ($bundle === false) {
    fwrite(STDERR, "Filament modal scroll-lock patch: support runtime is missing: {$bundlePath}\n");
    exit(1);
}

$alreadyPatched = substr_count($bundle, $replacement) === 1 && ! str_contains($bundle, $original);
$pristine = $alreadyPatched ? str_replace($replacement, $original, $bundle) : $bundle;
$gitBlob = static fn (string $bytes): string => sha1('blob '.strlen($bytes)."\0".$bytes);

if ($gitBlob($pristine) !== $reviewedBlob) {
    fwrite(STDERR, "Filament modal scroll-lock patch: unreviewed vendor runtime bytes; refusing to patch.\n");
    exit(1);
}

if ($alreadyPatched) {
    echo "Filament modal scroll-lock patch already applied.\n";
    exit(0);
}

if (substr_count($bundle, $original) !== 1 || str_contains($bundle, $replacement)) {
    fwrite(STDERR, "Filament modal scroll-lock patch: upstream runtime differs from the reviewed implementation; refusing to patch.\n");
    exit(1);
}

$updated = str_replace($original, $replacement, $bundle, $replacements);
if ($replacements !== 1 || file_put_contents($bundlePath, $updated) === false) {
    fwrite(STDERR, "Filament modal scroll-lock patch: failed to modify support runtime.\n");
    exit(1);
}

echo "Filament modal scroll-lock patched (single owner, native scroll geometry preserved).\n";
