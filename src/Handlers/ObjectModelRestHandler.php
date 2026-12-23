<?php

namespace Gems\Api\Handlers;

use Gems\Api\Middleware\ApiAuthenticationMiddleware;
use Gems\Api\Model\ModelApiHelper;
use Gems\Audit\AuditLog;
use Gems\Model\ModelGroup;
use Laminas\Db\Adapter\Adapter;
use Laminas\Permissions\Acl\Acl;
use Mezzio\Helper\UrlHelper;
use Mezzio\Router\RouteResult;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Zalt\Loader\ProjectOverloader;
use Zalt\Model\Data\DataReaderInterface;
use Zalt\Model\ObjectModelRepository;

class ObjectModelRestHandler extends ModelRestHandler
{
    protected array $modelGroups = [ModelGroup::API];

    public function __construct(
        EventDispatcherInterface $eventDispatcher,
        AuditLog $auditLog,
        ProjectOverloader $loader,
        UrlHelper $urlHelper,
        ModelApiHelper $modelApiHelper,
        Adapter $db,
        private readonly ObjectModelRepository $objectModelRepository,
        private readonly Acl $acl,
    ) {
        parent::__construct($eventDispatcher, $auditLog, $loader, $urlHelper, $modelApiHelper, $db);
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $options = $request->getAttribute(RouteResult::class)?->getMatchedRoute()->getOptions() ?? [];
        $this->modelGroups = $this->resolveModelGroups($request, $options);
        return parent::handle($request);
    }

    protected function resolveModelGroups(ServerRequestInterface $request, array $options): array
    {
        $method = $request->getMethod();

        if ($method !== 'GET') {
            return match ($method) {
                'POST' => [ModelGroup::API, ...ModelGroup::ACTION_GROUPS['create']],
                'PATCH' => [ModelGroup::API, ...ModelGroup::ACTION_GROUPS['edit']],
                'DELETE' => [ModelGroup::API, ...ModelGroup::ACTION_GROUPS['delete']],
                default => [ModelGroup::API],
            };
        }

        $role = $request->getAttribute(ApiAuthenticationMiddleware::CURRENT_USER_ROLE);
        $groups = [];
        foreach($options['objectGroupPermissions'] ?? [] as $group => $privileges) {
            foreach((array) $privileges as $privilege) {
                if ($role !== null && $this->acl->hasResource($privilege) && $this->acl->isAllowed($role, $privilege)) {
                    $groups[] = $group;
                    break;
                }
            }
        }
        $groups[] = ModelGroup::API;
        return $groups;
    }

    public function setModelName(DataReaderInterface|string $modelName): void
    {
        $model = $this->objectModelRepository->getModelFromMetaObject($modelName, $this->modelGroups);
        parent::setModelName($model);
    }
}