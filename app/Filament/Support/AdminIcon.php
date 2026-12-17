<?php

namespace App\Filament\Support;

enum AdminIcon: string
{
    case Dashboard = 'heroicon-o-home';
    case General = 'heroicon-o-globe-alt';
    case Pages = 'heroicon-o-rectangle-stack';
    case Home = 'heroicon-o-building-library';
    case Gallery = 'heroicon-o-photo';
    case Journal = 'heroicon-o-newspaper';
    case CustomPage = 'heroicon-o-identification';
    case NavigationNode = 'admin-node';
    case Analytics = 'heroicon-o-chart-bar';
    case Activity = 'heroicon-o-clock';
    case Storage = 'heroicon-o-circle-stack';
    case Preview = 'heroicon-o-viewfinder-circle';
    case Details = 'heroicon-o-magnifying-glass-circle';
    case Settings = 'heroicon-o-cog-6-tooth';
    case Materials = 'heroicon-o-swatch';
    case NotificationSuccess = 'heroicon-o-check-badge';
    case NotificationWarning = 'heroicon-o-exclamation-triangle';
    case NotificationDanger = 'heroicon-o-x-circle';
    case NotificationInfo = 'heroicon-o-information-circle';
    case PreviewZoom = 'heroicon-o-magnifying-glass';
    case PreviewZoomOut = 'heroicon-o-magnifying-glass-minus';
    case PreviewPan = 'heroicon-o-hand-raised';
    case Commit = 'heroicon-o-check-circle';
    case DialogSubmit = 'heroicon-o-check';
    case SubmitAll = 'admin-submit-all';
    case Artwork = 'heroicon-o-paint-brush';
    case BlogPost = 'heroicon-o-document';
    case Exhibition = 'heroicon-o-calendar';
    case Organizers = 'heroicon-o-user-group';
    case Venues = 'heroicon-o-map-pin';
    case Account = 'heroicon-o-user-circle';
    case Language = 'heroicon-o-language';
    case GeneratePassword = 'heroicon-o-sparkles';
    case PasswordReset = 'heroicon-o-key';
    case AuthenticatorEnable = 'heroicon-o-lock-closed';
    case AuthenticatorDisable = 'heroicon-o-lock-open';
    case Copy = 'heroicon-o-clipboard-document';
    case Clear = 'admin-eraser';
    case Filter = 'heroicon-o-funnel';
    case Add = 'heroicon-o-plus';
    case MoreActions = 'heroicon-o-ellipsis-horizontal';
    case Selection = 'heroicon-o-queue-list';

    case Back = 'heroicon-o-arrow-left';
    case Previous = 'heroicon-o-chevron-left';
    case Next = 'heroicon-o-chevron-right';
    case SignIn = 'heroicon-o-arrow-right-end-on-rectangle';
    case OpenPublic = 'heroicon-o-arrow-top-right-on-square';
    case OpenEntry = 'heroicon-o-inbox-arrow-down';
    case Redirect = 'heroicon-o-arrow-right';
    case Publish = 'heroicon-o-eye';
    case Unpublish = 'heroicon-o-eye-slash';
    case Edit = 'heroicon-o-pencil-square';
    case Remove = 'heroicon-o-x-mark';
    case Delete = 'heroicon-o-trash';
    case Detach = 'heroicon-o-link-slash';
    case Inspect = 'heroicon-o-magnifying-glass-plus';
    case Upload = 'heroicon-o-arrow-up-tray';
    case UploadDropzone = 'admin-upload-dropzone';
    case Refresh = 'heroicon-o-arrow-path';
    case ReclaimStorage = 'heroicon-o-archive-box-x-mark';
    case Undo = 'heroicon-o-arrow-uturn-left';
    case AddFromLibrary = 'heroicon-o-plus-circle';
    case MoveBetween = 'heroicon-o-arrows-right-left';
    case MoveUp = 'heroicon-o-arrow-up';
    case MoveDown = 'heroicon-o-arrow-down';
    case Schedule = 'heroicon-o-calendar-days';
    case Archive = 'heroicon-o-archive-box';
    case Download = 'heroicon-o-arrow-down-tray';
    case MarkRead = 'heroicon-o-envelope-open';
    case MarkUnread = 'heroicon-o-envelope';
    case Pin = 'heroicon-o-bookmark';
    case Pinned = 'heroicon-s-bookmark';
    case DeviceDesktop = 'heroicon-o-computer-desktop';
    case DeviceMobile = 'heroicon-o-device-phone-mobile';
    case ViewList = 'heroicon-o-list-bullet';
    case ViewGrid = 'heroicon-o-squares-2x2';
    case ViewDense = 'heroicon-o-bars-3';

    // Password visibility uses the same canonical glyphs as publication visibility.
    public const RevealPassword = self::Publish;

    public const HidePassword = self::Unpublish;

    public function mini(): string
    {
        return str_replace('heroicon-o-', 'heroicon-m-', $this->value);
    }
}
