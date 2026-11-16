<?php

namespace IlBronza\CRUD;

use App\Http\Controllers\Controller;
use Auth;
use Exception;
use IlBronza\Buttons\Button;
use IlBronza\CRUD\Helpers\ModelManagers\CrudModelFormHelper;
use IlBronza\CRUD\Http\Controllers\Traits\ReturnBackTrait;
use IlBronza\CRUD\Middleware\CRUDConcurrentUrlAlert;
use IlBronza\CRUD\Middleware\CRUDParseComasAndDots;
use IlBronza\CRUD\Scopes\ActiveScope;
use IlBronza\CRUD\Traits\CRUDFileParametersTrait;
use IlBronza\CRUD\Traits\CRUDFormTrait;
use IlBronza\CRUD\Traits\CRUDMethodsTrait;
use IlBronza\CRUD\Traits\CRUDModelBroadcastingTrait;
use IlBronza\CRUD\Traits\CRUDRoutingTrait;
use IlBronza\CRUD\Traits\IlBronzaPackages\CRUDExtraButtonsTrait;
use IlBronza\CRUD\Traits\Model\CRUDCacheAutomaticSetterTrait;
use IlBronza\Form\Traits\ExtraViewsTrait;
use IlBronza\UikitTemplate\Fetcher;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Log;
use function config;
use function d;
use function dd;
use function get_class;
use function implode;
use function in_array;
use function method_exists;
use function request;
use function trans;

class CRUD extends Controller
{
	use CRUDExtraButtonsTrait;
	use ExtraViewsTrait;
	use ReturnBackTrait;

	static $availableExtraViewsPositions = [
		'outherTop',
		'outherBottom',
		'innerTop',
		'innerBottom',
		'left',
		'right',
		'outherLeft',
		'outherRight'
	];

	static $availableFetchersPositions = [
		'top',
		'bottom',
		'left',
		'right',
	];

	public $mustPrintIntestation = null;
	public $relationshipsElements;
	public $relationshipsTableNames;
	public ?Model $modelInstance;
	public ?Model $plceholderModel = null;
	public ?bool $updateEditor = null;
	public $modelFormHelper;
	public $debug = false;
	public bool|string $caption;

	public bool $showTitle = true;
	public array $formParameters = [];
	public ?string $collapseStateKey = null;

	use CRUDFileParametersTrait;
	use CRUDFormTrait;
	use CRUDRoutingTrait;
	use CRUDMethodsTrait;
	use CRUDModelBroadcastingTrait;

	public $iframed;
	public $modelClass;
	public $neededTraits = ['IlBronza\CRUD\Traits\Model\CRUDModelTrait'];
	public $extraViews = [];

	public ? string $pageTitle;

	//general parameters
	public $pageLength;
	public $returnBack = false;
	public $avoidBackToList = false;
	public bool $showBackToList = true;
	public $avoidShowButton = false;
	public $showFormIntro = true;
	public $rowSelectCheckboxes = false;
	public bool $allowMassDeleting = false;
	public $indexFieldsGroups = ['index'];
	public $archivedFieldsGroups = ['archived'];
	public $indexCacheKey;
	public bool $useIndexCache = true;

	// index parameters
	public $canEditModelInstance = true;
	public $editModelInstanceUrl;
	public $editFormDivider = false;

	//show parameters
	public $createFormDivider = false;
	public $relationshipManager;
	public $showStickyButtonsNavbar = false;
	public $middlewareGuardedMethods = ['index', 'edit', 'update', 'create', 'store', 'delete'];

	public function __construct()
	{
        ini_set('memory_limit', "-1");
        
		if (method_exists(parent::class, '__construct'))
			parent::__construct();

		$this->setModelClass();

		$this->middleware('CRUDAllowedMethods:' . implode(",", $this->getAllowedMethods()));

		if (
			(in_array('destroy', $this->getAllowedMethods())) ||
			(in_array('forceDelete', $this->getAllowedMethods())) ||
			(in_array('bulkDelete', $this->getAllowedMethods()))
		)
			$this->middleware('CRUDCanDelete:' . $this->getModelClass())->only(['destroy', 'forceDelete', 'bulkDelete']);

		if (config('crud.useConcurrentRequestsAlert'))
			$this->middleware(CRUDConcurrentUrlAlert::class);

		//perchè si applica solo se non viene usato il metodo only()???
		$this->middleware('CRUDParseAjaxBooleansAndNull');
		$this->middleware(CRUDParseComasAndDots::class);

		$this->checkIfModelUsesTrait();

		$this->setFetchers();
	}

	static function getClassKey() : string
	{
		return Str::slug(static::class);
	}

	/**
	 * get subject model class
	 *
	 * @return string
	 **/
	public function getModelClass() : string
	{
		if (! $this->modelClass)
		{
			throw new Exception('public $modelClass non dichiarato nella classe estesa ' . get_class($this));
		}

		return $this->modelClass;
	}

	public function setPlaceholderModel()
	{
		$this->plceholderModel = $this->getModelClass()::make();
	}

	public function getPlaceholderModel() : ?Model
	{
		if (! $this->plceholderModel)
			$this->setPlaceholderModel();

		return $this->plceholderModel;
	}

	/**
	 * function to set $modelClass dinamically
	 **/
	public function setModelClass()
	{
		// example
		// $this->modelClass = config('someting.model');
	}

	public function getValidExtraViewsPositions() : array
	{
		return static::$availableExtraViewsPositions;
	}

	public function debugMode() : bool
	{
		return $this->debug;
	}

	public function isIframed()
	{
		return request()->input('iframed', false);
	}

	/**
	 * get subject model class's basename
	 *
	 * @return string
	 **/
	public function getModelClassBasename() : string
	{
		return class_basename($this->getModelClass());
	}

	public function findModel(string $key, array $relations = []) : ?Model
	{
		$query = $this->getFindModelQuery($key, $relations);

		$result = $query->find($key);

		$this->setModel($result);

		return $result;
	}

	public function getFindModelQuery(string $key, array $relations = []) : Builder
	{
		$query = $this->getModelClass()::query();

		$query->withoutGlobalScope(ActiveScope::NAME);

		foreach ($relations as $relation)
			$query->with($relation);

		return $query;
	}

	public function findModelWithTrashed(string $key, array $relations = []) : ?Model
	{
		$query = $this->getFindModelQuery($key)->onlyTrashed();

		return $query->find($key);
	}

	/**
	 * return camel plural class's basename used for routing
	 *
	 * example App\Models\Commercials\CommercialDocument becomes commercialDocuments
	 *
	 * @param $modelInstance
	 *
	 * @return string
	 **/
	public function getLcfirstPluralModelClassname($modelInstance) : string
	{
		return (Str::plural(
			Str::camel(
				class_basename($modelInstance)
			)
		));
	}

	/**
	 * return a button to create new given model instance
	 *
	 * @return Button
	 */
	public function getCreateNewModelButton() : Button
	{
		if (isset($this->parentModel))
			return $this->getModelClass()::getCreateChildButton($this->parentModel);

		return $this->getModelClass()::getCreateButton();
	}

	public function getReorderButton() : Button
	{
		return $this->getModelClass()::getReorderButton();
	}

	/**
	 * add extra view to default page. can be used in index, show, create, edit
	 *
	 * @param  string  $position
	 * @param  string  $view        //view name
	 * @param  array   $parameters  //view parameters
	 **/
	public function addFormExtraView(string $position, string $view, array $parameters = [])
	{
		$this->getModelFormHelper()->getForm()->addExtraView($position, $view, $parameters);
	}

	public function getModelFormHelper() : CrudModelFormHelper
	{
		return $this->modelFormHelper;
	}

	public function addFormFetcher(string $position, Fetcher $fetcher)
	{
		return $this->getModelFormHelper()->getForm()->addFetcher($position, $fetcher);
	}

	public function provideFormDefaultSettings() : array
	{
		$defaults = [];

		if ((! $this->isIframed()) && in_array('index', $this->allowedMethods) && (! $this->avoidBackToList()))
			$defaults['backToListUrl'] = $this->getIndexUrl();

		if (in_array('show', $this->allowedMethods) && (! $this->avoidShowButton()) && ($this->getModel()?->exists))
			$defaults['showElement'] = $this->getShowUrl();

		$defaults['buttonsNavbar'] = $this->getButtonsNavbar();

		if($url = $this->getReturnUrl())
			$defaults['cancelHref'] = $url;

		$defaults['showTitle'] = $this->showtitle();

		$defaults['saveAndNew'] = $this->hasSaveAndNew();
		$defaults['saveAndRefresh'] = $this->hasSaveAndRefresh();
		$defaults['saveAndCopy'] = $this->hasSaveAndCopy();

		$defaults['updateEditor'] = $this->hasUpdateEditor();

		$defaults = array_replace(
			$defaults,
			$this->getFormParameters()
		);

		if(! is_null($collapseStateKey = $this->getCollapseStateKey()))
			$defaults['collapseStateKey'] = $collapseStateKey;

		return $this->overrideWithCustomSettingsToDefaults($defaults);
	}

	public function getFormParameters() : array
	{
		return $this->formParameters;
	}

	public function getCollapseStateKey() : ?string
	{
		return $this->collapseStateKey;
	}

	public function avoidBackToList() : bool
	{
		if ($this->avoidBackToList)
			return true;

		return ! $this->showBackToList;
	}

	public function avoidShowButton() : bool
	{
		return $this->avoidShowButton;
	}

	public function getModel() : ?Model
	{
		if (isset($this->modelInstance))
			return $this->modelInstance;

		return null;
	}

	public function showTitle() : bool
	{
		return $this->showTitle;
	}

	public function requestHasRefreshRow()
	{
		return request()->refreshRow;
	}

	public function manageRelatedRefreshRow()
	{
		if(! method_exists($this, 'getRelationshipsManagerClass'))
			throw new \Exception('Missing relationships Manager class for ' . get_class($this));

			if(! $this->getRelationshipsManagerClass())
				throw new \Exception('Missing relationships Manager class for ' . get_class($this));

				$relationshipsManager = $this->setRelationshipsManager();

				return $relationshipsManager->manageRefreshRow();
	}

	public function hasUpdateEditor()
	{
		if (is_null($this->updateEditor))
			return config('form.updateEditor', false);

		return $this->updateEditor;
	}

	public function overrideWithCustomSettingsToDefaults(array $settings) : array
	{
		return $settings;
	}

	public function setModel(Model $model)
	{
		$this->modelInstance = $model;

		$this->modelInstance->setRouteBaseNamePrefix(
			$this->getRouteBaseNamePrefix()
		);
	}

	public function makeModel() : Model
	{
		$model = $this->getModelClass()::make();

		$parameters = $this->addParentModelAssociationParameter(
			$this->getModelDefaultParameters()
		);

		foreach ($parameters as $key => $value)
			$model->$key = $value;

		return $model;
	}

	public function getModelDefaultParameters() : array
	{
		return [];
	}

	public function modelHasAutomaticCache() : bool
	{
		return in_array(
			CRUDCacheAutomaticSetterTrait::class, class_uses_recursive($this->getModelClass())
		);
	}

	public function shareExtraViews()
	{
		if (count($this->extraViews))
		{
			throw new Exception('GESTIRE EXTRA VIEW PER SHOW E INDEX');
			view()->share('extraViews', $this->extraViews);
		}
	}

	public function calculatePageTitle() : ?string
	{
		if (request()->ajax())
			return null;

		if (isset($this->pageTitle))
			return $this->pageTitle;

		if ((! request()->route()) || (! $routeName = request()->route()->getName()))
			return config('app.name');

		$pagetTitleParameters = request()->route()->parameters();

		if($model = $this->getModel())
			$pagetTitleParameters['model'] = $model->getName();
		else
		{
			foreach(request()->route()->parameters as $name => $parameter)
			{
				if($parameter instanceOf Model)
				{
					$pagetTitleParameters['model'] = $parameter->getName();					
					$pagetTitleParameters[$name] = $parameter->getName();
				}
				else
					$pagetTitleParameters[$name] = $parameter;				
			}
		}

		if($this->parentModel ?? null)
			$pagetTitleParameters['parentModel'] = $this->parentModel->getName();

		if (method_exists($this, 'getPackageConfigName'))
		{
			return trans($this->getPackageConfigName() . '::routes.' . $routeName, $pagetTitleParameters);
		}

		// Log::critical('dichiara getPackageConfigName per il controller ' . get_class($this));

		return trans('routes.' . $routeName, ['model' => $this->getModel()?->getName()]);
	}

	public function getName() : ?string
	{
		return null;
	}

	public function getId() : ?string
	{
		return null;
	}

	public function setPageTitle(string $pageTitle = null)
	{
		if((! $pageTitle)&&(! $pageTitle = $this->calculatePageTitle()))
			return null;

		$this->pageTitle = $pageTitle;

		app('uikittemplate')->setPageTitle($pageTitle);
	}

	/**
	 * get controller's model translation file name prefix
	 *
	 * @return string
	 **/
	protected function getModelTranslationFileName() : string
	{
		$classNamePieces = explode('\\', $this->getModelClass());
		$className = array_pop($classNamePieces);

		return Str::plural(Str::camel($className));
	}

	private function checkIfModelUsesTrait()
	{
		//TODO RISOLVERE STA ROBA
		// foreach($this->neededTraits as $neededTrait)
		// 	if(! in_array($neededTrait, class_uses(new ($this->getModelClass())())))
		// 		throw new \Exception('add ' . $neededTrait . ' to model ' . $this->getModelClass());
	}
}
