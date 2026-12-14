async function updateSalesForceContact() {
    const rtscFormData = new FormData(rtscForm);
    rtscFormData.append('action', 'update_sf_contact');
    rtscFormData.append('nonce', rtscplugin.nonce);
    const rtscFormProps = Object.fromEntries(rtscFormData);
    
    try {
        // 1. Send the network request
        const response = await fetch(rtscplugin.ajaxurl, {
            method: 'POST',
            body: rtscFormData
        });
        
        // 2. Validate that the server answered with a successful status code
        if (!response.ok) {
        throw new Error(`HTTP error! Status: ${response.status}`);
        }
        
        // 3. Extract the JSON body data
        const data = await response.json();
        console.log('Success:', data);
    } catch (error) {
        // 4. Capture any network or processing issues
        console.error('Fetch failed:', error);
    }
}

const rtscForm = document.querySelector( 'form.rtsc__inner__form' );
if ( rtscForm ) {
	rtscForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        // Check for an email field
        const rtscEmailFields = rtscForm.querySelectorAll('input[type="email"]');
        if (rtscEmailFields.length === 0) {
            alert('This form needs one email address field.');
            return;
        } else if (rtscEmailFields.length > 1) {
            alert('This form can process only one email address field.');
            return;
        }

        // Process form
        updateSalesForceContact();
        // const rtscFormData = new FormData(rtscForm);
        // rtscFormData.append('action', 'update_sf_contact');
        // rtscFormData.append('nonce', rtscplugin.nonce);
        // const rtscFormProps = Object.fromEntries(rtscFormData);
        // console.log(rtscFormProps);
        // return fetch(rtscplugin.ajaxurl, {
        //     method: 'POST',
        //     body: rtscFormData
        // }).then((data) => {
        //     const response = data.json();
        //     console.log(response);
        // }).catch((error) => {
        //     console.log(error);
        // });
    });
}