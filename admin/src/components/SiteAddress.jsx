/**
 * This site's address with a Copy button: what an agent needs to connect
 * straight to this site. One row, shared by Agent setup's Connect directly
 * (#481) and the welcome's connect step (#483), so both say it the same way.
 */
import { CopyButton, Row, RowList } from '@plugpress/ui';
import { __ } from '@wordpress/i18n';
import { saddleData } from '../api';

export default function SiteAddress() {
	return (
		<RowList>
			<Row
				title={ __( 'This site’s address', 'saddle' ) }
				description={
					<code className="saddle-setup__address">
						{ saddleData.mcpUrl }
					</code>
				}
				actions={
					<CopyButton
						value={ saddleData.mcpUrl || '' }
						variant="secondary"
						size="sm"
						copiedLabel={ __( 'Copied', 'saddle' ) }
					>
						{ __( 'Copy', 'saddle' ) }
					</CopyButton>
				}
			/>
		</RowList>
	);
}
