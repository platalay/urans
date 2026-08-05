<?php

declare(strict_types=1);

class RandomForestTrainingService
{
    private DecisionTreeTrainingService $baseService;

    public function __construct(PDO $database, ?MLDatasetPackageService $datasetService = null)
    {
        $this->baseService = new DecisionTreeTrainingService($database, $datasetService);
    }

    public function createAndStart(array $request, int $createdBy): array
    {
        $request['algorithm'] = 'RANDOM_FOREST';
        return $this->baseService->createAndStart($request, $createdBy);
    }

    public function __call(string $name, array $arguments)
    {
        return $this->baseService->{$name}(...$arguments);
    }
}
