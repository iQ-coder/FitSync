<?php

namespace App\Models;

use App\Services\WebPush;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;

/** The server's own key pair for Web Push. Made the first time it is needed. */
class PushKey extends Model
{
    public $incrementing = false;

    protected $fillable = ['id', 'public_key', 'private_key'];

    protected $hidden = ['private_key'];

    protected $casts = ['private_key' => 'encrypted'];

    public static function current(): self
    {
        if ($key = self::find(1)) {
            try {
                $key->private_key;

                return $key;
            } catch (DecryptException) {
                // APP_KEY was changed: start again. Browsers subscribe anew when the app is opened.
                PushSubscription::query()->delete();
                $key->delete();
            }
        }

        [$public, $private] = WebPush::newKeyPair();

        // createOrFirst: two requests at the same moment end up with the same key.
        return self::createOrFirst(['id' => 1], ['public_key' => WebPush::encode($public), 'private_key' => $private]);
    }
}
