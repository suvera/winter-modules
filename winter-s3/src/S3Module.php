<?php
declare(strict_types=1);

namespace dev\winterframework\s3;

use Aws\S3\S3Client;
use dev\winterframework\core\app\WinterModule;
use dev\winterframework\core\context\ApplicationContext;
use dev\winterframework\core\context\ApplicationContextData;
use dev\winterframework\core\context\WinterBeanProviderContext;
use dev\winterframework\exception\BeansException;
use dev\winterframework\exception\ModuleException;
use dev\winterframework\stereotype\Module;
use dev\winterframework\type\TypeAssert;
use dev\winterframework\util\ModuleTrait;
use dev\winterframework\exception\code\ErrorCodeCatalog;
use dev\winterframework\s3\error\S3Error;

#[Module]
class S3Module implements WinterModule {
    use ModuleTrait;

    public function init(ApplicationContext $ctx, ApplicationContextData $ctxData): void {
        $ctx->beanByClass(ErrorCodeCatalog::class)->register(S3Error::class, ['S3']);
    }

    public function begin(ApplicationContext $ctx, ApplicationContextData $ctxData): void {
        $moduleDef = $ctx->getModule(static::class);
        $config = $this->retrieveConfiguration($ctx, $ctxData, $moduleDef);


        if (!isset($config['s3']) || !is_array($config['s3'])) {
            return;
        }
        foreach ($config['s3'] as $s3Config) {
            TypeAssert::array($s3Config, 'Invalid s3-config');
            $this->buildS3Template($s3Config, $ctx, $ctxData);
        }
    }

    protected function buildS3Template(
        array $s3Config,
        ApplicationContext $ctx,
        ApplicationContextData $ctxData
    ): void {
        /** @var WinterBeanProviderContext $beanFactory */
        $beanFactory = $ctxData->getBeanProvider();

        $this->checkConfig($s3Config, $ctx);

        $beanName = $s3Config['name'];
        
        if ($ctx->hasBeanByName($beanName)) {
            throw new BeansException("Bean already exist with name '" . $beanName
                . "' S3-Config,  conflicts with other bean")->withWinterErrorCode(S3Error::BEAN_NAME_CONFLICT);
        }

        unset($s3Config['name']);

        $s3Client = S3Util::buildClient($s3Config);

        $tpl = new S3Template($s3Client);

        $beanFactory->registerInternalBean(
            $tpl,
            S3Template::class,
            !$ctx->hasBeanByClass(S3Template::class),
            $beanName,
            true
        );
    }

    protected function checkConfig(array &$s3Config, ApplicationContext $ctx): void {
        TypeAssert::arrayItemNotEmpty($s3Config, 'name', 's3-config must have "name" ');
        TypeAssert::arrayItemNotEmpty($s3Config, 'region', 's3-config must have "region" ');
        TypeAssert::arrayItemNotEmpty($s3Config, 'version', 's3-config must have "version" ');

        $this->setCallableConfig($s3Config, 'credentials', $ctx);
        // Winter Boot flattens a map-form credentials block into dotted keys
        // (credentials.key, ...); reassemble it (list-form is unwrapped above).
        if (!isset($s3Config['credentials'])) {
            [$dotted, $s3Config] = S3Util::extractDottedValues($s3Config, 'credentials');
            if ($dotted !== []) {
                $s3Config['credentials'] = $dotted;
            }
        }
        $this->setCallableConfig($s3Config, 'endpoint_provider', $ctx);
        $this->setCallableConfig($s3Config, 'endpoint_discovery', $ctx);
        $this->setCallableConfig($s3Config, 'use_arn_region', $ctx);

        $this->setCallableConfig($s3Config, 'csm', $ctx);
        $this->setCallableConfig($s3Config, 'signature_provider', $ctx);
        $this->setCallableConfig($s3Config, 'api_provider', $ctx);

        $this->setCallableConfig($s3Config, 'http_handler', $ctx);
        $this->setCallableConfig($s3Config, 'handler', $ctx);

        // Winter Boot flattens a map-form http block into dotted keys
        // (http.verify, ...); reassemble it before the list-unwrap below.
        if (!isset($s3Config['http'])) {
            [$dotted, $s3Config] = S3Util::extractDottedValues($s3Config, 'http');
            if ($dotted !== []) {
                $s3Config['http'] = $dotted;
            }
        }

        if (isset($s3Config['http'])) {
            if (is_array($s3Config['http']) && isset($s3Config['http'][0])) {
                $s3Config['http'] = $s3Config['http'][0];
            } else if (!is_array($s3Config['http'])) {
                throw new ModuleException('s3-config has mis-configured "http", must be array ')
                    ->withWinterErrorCode(S3Error::INVALID_HTTP_CONFIG);
            }
        }
    }

    protected function setCallableConfig(
        array &$s3Config,
        string $key,
        ApplicationContext $ctx
    ): void {

        if (!isset($s3Config[$key])) {
            return;
        }
        $value = $s3Config[$key];
        if (is_array($value) && isset($value[0])) {
            $s3Config[$key] = $value[0];
        } else if (!is_bool($value)) {
            $s3Config[$key] = new $value($ctx);
        }
    }
}