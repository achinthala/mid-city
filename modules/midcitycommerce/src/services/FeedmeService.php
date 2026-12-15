<?php

namespace modules\midcitycommerce\services;

use craft\base\Component;
use modules\midcitycommerce\services\feedme\CSVImportService;
use modules\midcitycommerce\services\feedme\OrderImportService;
use modules\midcitycommerce\services\feedme\ProductImportService;

class FeedmeService extends Component {


    /**
     * @var CSVImportService csvImportService
     */
    private $csvImportService;

    /**
     * @var OrderImportService orderImportService
     */
    private $orderImportService;

    /**
     * @var ProductImportService productImportService
     */
    private $productImportService;


    public function __construct(array $config = []) {

        $this->csvImportService = new CSVImportService();
        $this->orderImportService = new OrderImportService();
        $this->productImportService = new ProductImportService();
        
        parent::__construct($config);
    }

    public function loadEventHandlers() {

        $this->csvImportService->loadEventHandlers();
        $this->orderImportService->loadEventHandlers();
        $this->productImportService->loadEventHandlers();
    }



}