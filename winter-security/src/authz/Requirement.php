<?php
declare(strict_types=1);

namespace dev\winterframework\security\authz;

use dev\winterframework\security\core\Principal;

/** One requirement of the rule layer or the attribute layer. */
final readonly class Requirement {
    /**
     * @param list<string> $roles
     * @param list<string> $scopes
     * @param list<string> $authorities
     * @param bool $all every listed value is required (default: any one)
     */
    public function __construct(
        public Access $access,
        public array $roles = [],
        public array $scopes = [],
        public array $authorities = [],
        public bool $all = false,
    ) {
    }

    public static function of(Access $access): self {
        return new self($access);
    }

    /** Roles/scopes/authorities; all three empty means "authenticated". */
    public static function lists(array $roles, array $scopes, array $authorities, bool $all = false): self {
        if (empty($roles) && empty($scopes) && empty($authorities)) {
            return new self(Access::AUTHENTICATED);
        }
        return new self(Access::REQUIRE, array_values($roles), array_values($scopes), array_values($authorities), $all);
    }

    public function needsPrincipal(): bool {
        return $this->access !== Access::PERMIT_ALL;
    }

    /** Only scopes are listed (a failure is "insufficient_scope"). */
    public function isScopeOnly(): bool {
        return $this->access === Access::REQUIRE && !empty($this->scopes)
            && empty($this->roles) && empty($this->authorities);
    }

    public function satisfiedBy(?Principal $p): bool {
        return match ($this->access) {
            Access::PERMIT_ALL => true,
            Access::DENY_ALL => false,
            Access::AUTHENTICATED => $p !== null,
            Access::REQUIRE => $p !== null && $this->listsMatch($p),
        };
    }

    private function listsMatch(Principal $p): bool {
        $checks = [];
        foreach ($this->roles as $r) {
            $checks[] = $p->hasRole($r);
        }
        foreach ($this->scopes as $s) {
            $checks[] = $p->hasScope($s);
        }
        foreach ($this->authorities as $a) {
            $checks[] = $p->hasAuthority($a);
        }
        return $this->all ? !in_array(false, $checks, true) : in_array(true, $checks, true);
    }
}
