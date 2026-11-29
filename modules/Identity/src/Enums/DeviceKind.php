<?php

declare(strict_types=1);

namespace Modules\Identity\Enums;

/**
 * What kind of phone or computer a device is, read from the User-Agent header (DeviceLabel).
 */
enum DeviceKind: string
{
    case Android = 'android';
    case Iphone = 'iphone';
    case Ipad = 'ipad';
    case Windows = 'windows';
    case Mac = 'mac';
    case Linux = 'linux';
    case Other = 'other';

    /** The kind for people: "Android phone", "Mac"... */
    public function label(): string
    {
        return (string) __('identity.devices.kind.'.$this->value);
    }

    /** The title for the device the member is using now: "This phone", "This computer"... */
    public function currentLabel(): string
    {
        return (string) __('identity.devices.current.'.$this->value);
    }
}
