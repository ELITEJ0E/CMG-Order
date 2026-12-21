<?php

namespace App\Customer\SignIn;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

/**
 * Writes the ES256 key that signs Member Tokens (ADR-030) to `cdp.member_tokens.private_key_path`, readable by its
 * owner only, unless it is there: a new key would end every token signed with the old one. bin/setup runs it; in
 * production the key comes from MEMBER_TOKEN_PRIVATE_KEY instead.
 */
#[Signature('member-tokens:key')]
#[Description('Write the key that signs Member Tokens, unless it exists')]
final class MakeMemberTokenKey extends Command
{
    public function handle(): int
    {
        $path = (string) config('cdp.member_tokens.private_key_path');

        if (File::exists($path)) {
            $this->components->info("The Member Token key is at {$path} already.");

            return self::SUCCESS;
        }

        File::ensureDirectoryExists(dirname($path));
        File::put($path, MemberTokens::newKey());
        File::chmod($path, 0600);
        $this->components->info("Wrote the Member Token key to {$path}.");

        return self::SUCCESS;
    }
}
