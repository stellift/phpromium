<?php

declare(strict_types=1);

namespace Phpromium\Shell\Icons;

enum Icon: string
{
    case Sidebar = '<rect x="2" y="3" width="12" height="10" rx="2.5"/><path d="M6.5 3v10"/>';
    case Back = '<path d="M13 8H3M7.2 3.8 3 8l4.2 4.2"/>';
    case Forward = '<path d="M3 8h10M8.8 3.8 13 8l-4.2 4.2"/>';
    case Reload = '<path d="M13 8a5 5 0 1 1-1.6-3.7M13.2 2.4v2.8h-2.8"/>';
    case Plus = '<path d="M8 3.2v9.6M3.2 8h9.6"/>';
    case Close = '<path d="M4.6 4.6l6.8 6.8M11.4 4.6l-6.8 6.8"/>';
    case Search = '<circle cx="7" cy="7" r="4.2"/><path d="M10.2 10.2 13.6 13.6"/>';
    case Globe = '<circle cx="8" cy="8" r="5.6"/><path d="M2.4 8h11.2M8 2.4c-3.2 3.4-3.2 7.8 0 11.2M8 2.4c3.2 3.4 3.2 7.8 0 11.2"/>';
    case Lock = '<rect x="3.4" y="7" width="9.2" height="6.4" rx="1.8"/><path d="M5.4 7V5.2a2.6 2.6 0 0 1 5.2 0V7"/>';
    case File = '<path d="M4 2.4h5l3 3v8.2H4zM8.8 2.6v3h3"/>';
    case Clock = '<circle cx="8" cy="8" r="5.6"/><path d="M8 4.6V8l2.4 1.6"/>';
    case Tab = '<rect x="2.4" y="4" width="11.2" height="8" rx="2"/><path d="M2.6 7h10.8"/>';
    case Contrast = '<circle cx="8" cy="8" r="5.6"/><path d="M8 2.4v11.2M9.7 3v10M11.4 4v8M12.8 5.600v4.800"/>';
    case Moon = '<path d="M13 9.6A5.4 5.4 0 0 1 6.4 3a5.4 5.4 0 1 0 6.6 6.6z"/>';
    case Sun = '<circle cx="8" cy="8" r="2.8"/><path d="M8 1.8v1.4M8 12.8v1.4M1.8 8h1.4M12.8 8h1.4M3.6 3.6l1 1M11.4 11.4l1 1M12.4 3.6l-1 1M4.6 11.4l-1 1"/>';
    case Minimize = '<path stroke-width="1" d="M3.500 8.500h9"/>';
    case Maximize = '<rect stroke-width="1" x="3.500" y="3.500" width="9" height="9" rx="2.200"/>';
    case Restore = '<path stroke-width="1" d="M6 3.500h4.500a2 2 0 0 1 2 2V10"/><rect stroke-width="1" x="3.500" y="5.500" width="7" height="7" rx="1.800"/>';
    case CloseWindow = '<path stroke-width="1.2" d="M4 4l8 8M12 4l-8 8"/>';
}
