# Winter Boot Modules

Winter boot [https://github.com/suvera/winter-boot](https://github.com/suvera/winter-boot) eco system and functional Dependencies


## Setup

```shell

composer require suvera/winter-modules

# Check module specific documentation below to enable
```

**2.4.0:** adds the [Security](winter-security/) module, the Redis store for `#[RateLimited]` and error codes on every module exception. winter-modules 2.4 needs winter-boot 2.4 or newer: module exceptions carry winter-boot error codes (areas `REDIS`, `MEMC`, `KAFKA`, `S3`, `SQS`, `OSRCH`, `DTCE`, `SAML`, `SCIM`), and each module registers its codes at startup.

## Modules

- [Apache Kafka](winter-kafka/)
- [AWS SQS](winter-sqs/)
- [Redis](winter-data-redis/)
- [Memcache](winter-data-memcache/)
- [Distributed Task Computing Engine](winter-dtce/)
- [S3 Like Storage](winter-s3/)
- [Open Search](winter-opensearch/)
- [SCIM 2.0 server](winter-scim/)
- [SAML 2.0 service provider](winter-saml/)
- [Security (JWT, path rules, #[Secured], #[PreAuthorize])](winter-security/)

Planned: Cassandra, MongoDB.