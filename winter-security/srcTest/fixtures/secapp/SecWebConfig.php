<?php
declare(strict_types=1);

namespace test\winterframework\security\fixtures\secapp;

use dev\winterframework\core\web\config\InterceptorRegistry;
use dev\winterframework\core\web\config\WebMvcConfigurer;
use dev\winterframework\stereotype\Configuration;

#[Configuration(name: 'webMvcConfigurer')]
class SecWebConfig implements WebMvcConfigurer {
    public function addInterceptors(InterceptorRegistry $registry): void {
        $registry->addInterceptor(new AppInterceptor(), '.*');
    }
}
