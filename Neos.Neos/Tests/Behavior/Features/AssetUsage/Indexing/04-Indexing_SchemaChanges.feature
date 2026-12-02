@flowEntities
Feature: Build index after node type schema changes

  Background:
    Given using the following content dimensions:
      | Identifier | Values  | Generalizations |
      | language   | de, gsw | gsw->de         |
    And using the following node types:
    """yaml
    'Neos.ContentRepository.Testing:NodeWithAssetProperties':
      properties:
        text:
          type: string
        asset:
          type: Neos\Media\Domain\Model\Asset
        assets:
          type: array<Neos\Media\Domain\Model\Asset>
    """
    And using identifier "default", I define a content repository
    And I am in content repository "default"
    And the command CreateRootWorkspace is executed with payload:
      | Key                  | Value                |
      | workspaceName        | "live"               |
      | workspaceTitle       | "Live"               |
      | workspaceDescription | "The live workspace" |
      | newContentStreamId   | "cs-identifier"      |

    And I am in workspace "live"
    And I am in dimension space point {"language": "de"}
    And I am user identified by "initiating-user-identifier"
    And the command CreateRootNodeAggregateWithNode is executed with payload:
      | Key             | Value                         |
      | nodeAggregateId | "lady-eleonode-rootford"      |
      | nodeTypeName    | "Neos.ContentRepository:Root" |

    When an asset exists with id "asset-1"
    And an asset exists with id "asset-2"

  Scenario: Usages of a node type that no longer exists are kept by the index and by a replay
    When the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId        | nodeName | parentNodeAggregateId  | nodeTypeName                                           | initialPropertyValues                                  |
      | sir-david-nodenborough | node     | lady-eleonode-rootford | Neos.ContentRepository.Testing:NodeWithAssetProperties | {"asset": "Asset:asset-1", "text": "asset://asset-2"} |

    And I change the node types in content repository "default" to:
    """yaml
    'Neos.ContentRepository.Testing:SomeOtherNodeType': {}
    """

    When I run the AssetUsageIndexingProcessor with rootNodeTypeName "Neos.ContentRepository:Root"
    Then I expect the last asset usage index to have succeeded
    And I expect the AssetUsageService to have the following AssetUsages:
      | assetId | nodeAggregateId        | propertyName | workspaceName | originDimensionSpacePoint |
      | asset-1 | sir-david-nodenborough | asset        | live          | {"language": "de"}        |
      | asset-2 | sir-david-nodenborough | text         | live          | {"language": "de"}        |

    When I replay the contentGraph projection
    Then I expect the AssetUsageService to have the following AssetUsages:
      | assetId | nodeAggregateId        | propertyName | workspaceName | originDimensionSpacePoint |
      | asset-1 | sir-david-nodenborough | asset        | live          | {"language": "de"}        |
      | asset-2 | sir-david-nodenborough | text         | live          | {"language": "de"}        |

  Scenario: Usages in a property that is no longer declared are kept by the index and by a replay
    When the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId        | nodeName | parentNodeAggregateId  | nodeTypeName                                           | initialPropertyValues           |
      | sir-david-nodenborough | node     | lady-eleonode-rootford | Neos.ContentRepository.Testing:NodeWithAssetProperties | {"assets": ["Asset:asset-1"]} |

    And I change the node types in content repository "default" to:
    """yaml
    'Neos.ContentRepository.Testing:NodeWithAssetProperties':
      properties:
        text:
          type: string
    """

    When I run the AssetUsageIndexingProcessor with rootNodeTypeName "Neos.ContentRepository:Root"
    Then I expect the last asset usage index to have succeeded
    And I expect the AssetUsageService to have the following AssetUsages:
      | assetId | nodeAggregateId        | propertyName | workspaceName | originDimensionSpacePoint |
      | asset-1 | sir-david-nodenborough | assets       | live          | {"language": "de"}        |

    When I replay the contentGraph projection
    Then I expect the AssetUsageService to have the following AssetUsages:
      | assetId | nodeAggregateId        | propertyName | workspaceName | originDimensionSpacePoint |
      | asset-1 | sir-david-nodenborough | assets       | live          | {"language": "de"}        |

  Scenario: Usages of a variant of a node type that no longer exists are kept by the index and by a replay
    When the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId        | nodeName | parentNodeAggregateId  | nodeTypeName                                           | initialPropertyValues      |
      | sir-david-nodenborough | node     | lady-eleonode-rootford | Neos.ContentRepository.Testing:NodeWithAssetProperties | {"asset": "Asset:asset-1"} |
    And the command CreateNodeVariant is executed with payload:
      | Key             | Value                    |
      | nodeAggregateId | "sir-david-nodenborough" |
      | sourceOrigin    | {"language":"de"}        |
      | targetOrigin    | {"language":"gsw"}       |

    And I change the node types in content repository "default" to:
    """yaml
    'Neos.ContentRepository.Testing:SomeOtherNodeType': {}
    """

    When I run the AssetUsageIndexingProcessor with rootNodeTypeName "Neos.ContentRepository:Root"
    Then I expect the last asset usage index to have succeeded
    And I expect the AssetUsageService to have the following AssetUsages:
      | assetId | nodeAggregateId        | propertyName | workspaceName | originDimensionSpacePoint |
      | asset-1 | sir-david-nodenborough | asset        | live          | {"language": "de"}        |
      | asset-1 | sir-david-nodenborough | asset        | live          | {"language": "gsw"}       |

    When I replay the contentGraph projection
    Then I expect the AssetUsageService to have the following AssetUsages:
      | assetId | nodeAggregateId        | propertyName | workspaceName | originDimensionSpacePoint |
      | asset-1 | sir-david-nodenborough | asset        | live          | {"language": "de"}        |
      | asset-1 | sir-david-nodenborough | asset        | live          | {"language": "gsw"}       |
