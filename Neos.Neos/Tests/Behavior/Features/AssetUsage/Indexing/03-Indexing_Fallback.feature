@flowEntities
Feature: Build index for nodes below fallback nodes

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

  Scenario: A node below a node that is only visible by fallback is indexed
    When the following CreateNodeAggregateWithNode commands are executed:
      | nodeAggregateId        | nodeName   | parentNodeAggregateId  | nodeTypeName                                           | initialPropertyValues      | originDimensionSpacePoint |
      | sir-david-nodenborough | node       | lady-eleonode-rootford | Neos.ContentRepository.Testing:NodeWithAssetProperties | {"asset": "Asset:asset-1"} | {"language": "de"}        |
      | nody-mc-nodeface       | child-node | sir-david-nodenborough | Neos.ContentRepository.Testing:NodeWithAssetProperties | {"asset": "Asset:asset-2"} | {"language": "gsw"}       |

    Then I expect the AssetUsageService to have the following AssetUsages:
      | assetId | nodeAggregateId        | propertyName | workspaceName | originDimensionSpacePoint |
      | asset-1 | sir-david-nodenborough | asset        | live          | {"language": "de"}        |
      | asset-2 | nody-mc-nodeface       | asset        | live          | {"language": "gsw"}       |

    When I run the AssetUsageIndexingProcessor with rootNodeTypeName "Neos.ContentRepository:Root"
    Then I expect the last asset usage index to have succeeded
    And I expect the AssetUsageService to have the following AssetUsages:
      | assetId | nodeAggregateId        | propertyName | workspaceName | originDimensionSpacePoint |
      | asset-1 | sir-david-nodenborough | asset        | live          | {"language": "de"}        |
      | asset-2 | nody-mc-nodeface       | asset        | live          | {"language": "gsw"}       |
