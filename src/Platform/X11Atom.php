<?php

declare(strict_types=1);

namespace Phpromium\Platform;

enum X11Atom: string
{
    case Protocols = 'WM_PROTOCOLS';
    case DeleteWindow = 'WM_DELETE_WINDOW';
    case ChangeState = 'WM_CHANGE_STATE';
    case Utf8String = 'UTF8_STRING';
    case Title = '_NET_WM_NAME';
    case Icon = '_NET_WM_ICON';
    case Supported = '_NET_SUPPORTED';
    case SupportingWindow = '_NET_SUPPORTING_WM_CHECK';
    case Compositor = '_NET_WM_CM_S0';
    case State = '_NET_WM_STATE';
    case MaximizedHorizontally = '_NET_WM_STATE_MAXIMIZED_HORZ';
    case MaximizedVertically = '_NET_WM_STATE_MAXIMIZED_VERT';
    case FullScreen = '_NET_WM_STATE_FULLSCREEN';
    case Focused = '_NET_WM_STATE_FOCUSED';
    case MoveResize = '_NET_WM_MOVERESIZE';
    case OpaqueRegion = '_NET_WM_OPAQUE_REGION';
    case SyncRequest = '_NET_WM_SYNC_REQUEST';
    case SyncCounter = '_NET_WM_SYNC_REQUEST_COUNTER';
    case MotifHints = '_MOTIF_WM_HINTS';
    case FrameExtents = '_GTK_FRAME_EXTENTS';
    case EdgeConstraints = '_GTK_EDGE_CONSTRAINTS';
    case ShowMenu = '_GTK_SHOW_WINDOW_MENU';
}
